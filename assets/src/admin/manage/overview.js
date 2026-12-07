/**
 * LMS → Overview: sales and enrollments over a period (the free part of plan G5). Headline
 * numbers as tiles with the previous period beside them; one single-series bar chart per
 * measure (never two scales on one chart), each with a hover tooltip and a table view.
 */
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { dateI18n } from '@wordpress/date';
import { SelectControl, Spinner } from '@wordpress/components';

import { NS, NoticeBar } from './shared';

const locale = ( document.documentElement.lang || 'en' ).replace( '_', '-' );

/**
 * A money formatter for minor units in a currency.
 *
 * @param {string} currency ISO code.
 * @return {Function} Formatter.
 */
function moneyFormat( currency ) {
	if ( ! currency ) {
		return ( v ) => String( v );
	}
	const intl = new Intl.NumberFormat( locale, {
		style: 'currency',
		currency,
	} );
	const digits = intl.resolvedOptions().maximumFractionDigits;
	return ( minor ) => intl.format( minor / 10 ** digits );
}

const count = new Intl.NumberFormat( locale );

/**
 * "Nice" ticks from 0 to the maximum. Every chart counts whole things (enrollments, or money
 * in minor units), so a step is a whole number: never 0.25 of an enrollment.
 *
 * @param {number} max Largest value.
 * @return {number[]} Ticks.
 */
export function ticks( max ) {
	if ( max <= 0 ) {
		return [ 0, 1 ];
	}
	const rough = max / 4;
	const power = 10 ** Math.floor( Math.log10( rough ) );
	const step = Math.max(
		1,
		[ 1, 2, 2.5, 5, 10 ]
			.map( ( m ) => m * power )
			.find( ( s ) => s >= rough && Number.isInteger( s ) ) ||
			Math.ceil( rough )
	);
	const out = [];
	for ( let v = 0; v <= max + step * 0.001; v += step ) {
		out.push( Math.round( v * 1000 ) / 1000 );
	}
	if ( out[ out.length - 1 ] < max ) {
		out.push( out[ out.length - 1 ] + step );
	}
	return out;
}

export function BarChart( { id, title, points, format } ) {
	const wrap = useRef();
	const [ width, setWidth ] = useState( 640 );
	const [ hover, setHover ] = useState( null );
	useEffect( () => {
		const node = wrap.current;
		if ( ! node || ! window.ResizeObserver ) {
			return;
		}
		const observer = new window.ResizeObserver( ( [ entry ] ) =>
			setWidth( Math.max( 280, entry.contentRect.width ) )
		);
		observer.observe( node );
		return () => observer.disconnect();
	}, [] );

	const height = 220;
	const pad = { top: 12, right: 8, bottom: 26, left: 64 };
	const max = Math.max( ...points.map( ( p ) => p.value ), 0 );
	const scale = ticks( max );
	const top = scale[ scale.length - 1 ] || 1;
	const plotW = width - pad.left - pad.right;
	const plotH = height - pad.top - pad.bottom;
	const slot = plotW / points.length;
	const gap = 2;
	const barW = Math.max( 1, slot - gap );
	const y = ( v ) => pad.top + plotH - ( Math.max( 0, v ) / top ) * plotH;
	const every = Math.ceil(
		points.length / Math.max( 2, Math.floor( plotW / 72 ) )
	);
	const label = ( day ) => dateI18n( 'M j', `${ day }T12:00:00` );
	const total = points.reduce( ( sum, p ) => sum + p.value, 0 );

	return (
		<section className="publms-chart" aria-labelledby={ `${ id }-title` }>
			<h2 id={ `${ id }-title` } className="publms-chart__title">
				{ title }
			</h2>
			<div className="publms-chart__plot" ref={ wrap }>
				<svg
					width={ width }
					height={ height }
					role="img"
					aria-label={ sprintf(
						/* translators: 1: chart title, 2: total. */
						__(
							'%1$s, %2$s in all. The table below has every day.',
							'wpinterface-lms'
						),
						title,
						format( total )
					) }
				>
					{ scale.map( ( t ) => (
						<g key={ t }>
							<line
								className="publms-chart__grid"
								x1={ pad.left }
								x2={ width - pad.right }
								y1={ y( t ) }
								y2={ y( t ) }
							/>
							<text
								className="publms-chart__tick"
								x={ pad.left - 8 }
								y={ y( t ) }
								dy="0.32em"
								textAnchor="end"
							>
								{ format( t ) }
							</text>
						</g>
					) ) }
					{ points.map( ( p, i ) => {
						const x = pad.left + i * slot + gap / 2;
						const h = Math.max( 0, y( 0 ) - y( p.value ) );
						const r = Math.min( 4, barW / 2, h );
						return (
							<g key={ p.day }>
								{ h > 0 && (
									<path
										className={ `publms-chart__bar${ hover === i ? ' is-hover' : '' }` }
										d={ `M${ x },${ y( 0 ) } V${ y( p.value ) + r } Q${ x },${ y( p.value ) } ${ x + r },${ y( p.value ) } H${ x + barW - r } Q${ x + barW },${ y( p.value ) } ${ x + barW },${ y( p.value ) + r } V${ y( 0 ) } Z` }
									/>
								) }
								{ /* A hit target the full height of the day, wider than the bar. */ }
								<rect
									className="publms-chart__hit"
									x={ pad.left + i * slot }
									y={ pad.top }
									width={ slot }
									height={ plotH }
									onPointerEnter={ () => setHover( i ) }
									onPointerLeave={ () => setHover( null ) }
								/>
								{ i % every === 0 && (
									<text
										className="publms-chart__tick"
										x={ x + barW / 2 }
										y={ height - 8 }
										textAnchor="middle"
									>
										{ label( p.day ) }
									</text>
								) }
							</g>
						);
					} ) }
					<line
						className="publms-chart__axis"
						x1={ pad.left }
						x2={ width - pad.right }
						y1={ y( 0 ) }
						y2={ y( 0 ) }
					/>
				</svg>
				{ null !== hover && points[ hover ] && (
					<div
						className="publms-chart__tooltip"
						style={ {
							left: Math.min(
								width - 150,
								Math.max(
									0,
									pad.left + hover * slot + slot / 2 - 75
								)
							),
							top: Math.max( 0, y( points[ hover ].value ) - 56 ),
						} }
					>
						<span>
							{ dateI18n(
								'D, M j, Y',
								`${ points[ hover ].day }T12:00:00`
							) }
						</span>
						<strong>{ format( points[ hover ].value ) }</strong>
					</div>
				) }
			</div>
			<details className="publms-chart__table">
				<summary>
					{ __( 'Show as a table', 'wpinterface-lms' ) }
				</summary>
				<table className="widefat striped">
					<thead>
						<tr>
							<th scope="col">
								{ __( 'Day', 'wpinterface-lms' ) }
							</th>
							<th scope="col">{ title }</th>
						</tr>
					</thead>
					<tbody>
						{ points.map( ( p ) => (
							<tr key={ p.day }>
								<td>
									{ dateI18n(
										'D, M j, Y',
										`${ p.day }T12:00:00`
									) }
								</td>
								<td>{ format( p.value ) }</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</details>
		</section>
	);
}

export function Tile( { label, value, now, before } ) {
	let change = null;
	if ( before > 0 ) {
		const pct = Math.round( ( ( now - before ) / before ) * 100 );
		change = sprintf(
			/* translators: %s: signed percentage. */
			__( '%s vs previous period', 'wpinterface-lms' ),
			`${ pct > 0 ? '+' : '' }${ pct }%`
		);
	} else if ( now > 0 ) {
		change = __( 'New this period', 'wpinterface-lms' );
	}
	return (
		<div className="publms-tile">
			<span className="publms-tile__label">{ label }</span>
			<span className="publms-tile__value">{ value }</span>
			{ change && (
				<span className="publms-tile__change">{ change }</span>
			) }
		</div>
	);
}

export function Overview() {
	const [ days, setDays ] = useState( 30 );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( null );
	useEffect( () => {
		setData( null );
		apiFetch( { path: `${ NS }/reports/overview?days=${ days }` } )
			.then( setData )
			.catch( ( e ) => setError( e.message ) );
	}, [ days ] );
	const money = useMemo(
		() => moneyFormat( data?.currency ),
		[ data?.currency ]
	);
	const number = ( v ) => count.format( v );

	return (
		<div className="publms-overview">
			<div className="publms-overview__bar">
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Period', 'wpinterface-lms' ) }
					value={ String( days ) }
					options={ [
						{
							value: '7',
							label: __( 'Last 7 days', 'wpinterface-lms' ),
						},
						{
							value: '30',
							label: __( 'Last 30 days', 'wpinterface-lms' ),
						},
						{
							value: '90',
							label: __( 'Last 90 days', 'wpinterface-lms' ),
						},
						{
							value: '365',
							label: __( 'Last 12 months', 'wpinterface-lms' ),
						},
					] }
					onChange={ ( v ) => setDays( Number( v ) ) }
				/>
			</div>
			<NoticeBar
				notice={ error && { status: 'error', text: error } }
				onRemove={ () => setError( null ) }
			/>
			{ ! data && ! error && <Spinner /> }
			{ data && (
				<>
					<div className="publms-tiles">
						<Tile
							label={ __( 'Net sales', 'wpinterface-lms' ) }
							value={ data.formatted.sales }
							now={ data.totals.sales }
							before={ data.previous.sales }
						/>
						<Tile
							label={ __( 'Paid orders', 'wpinterface-lms' ) }
							value={ number( data.totals.orders ) }
							now={ data.totals.orders }
							before={ data.previous.orders }
						/>
						<Tile
							label={ __( 'New enrollments', 'wpinterface-lms' ) }
							value={ number( data.totals.enrolled ) }
							now={ data.totals.enrolled }
							before={ data.previous.enrolled }
						/>
						<Tile
							label={ __(
								'Courses completed',
								'wpinterface-lms'
							) }
							value={ number( data.totals.completed ) }
							now={ data.totals.completed }
							before={ data.previous.completed }
						/>
					</div>
					<div className="publms-overview__charts">
						<BarChart
							id="publms-sales"
							title={ __(
								'Net sales per day',
								'wpinterface-lms'
							) }
							points={ data.sales }
							format={ money }
						/>
						<BarChart
							id="publms-enrolled"
							title={ __(
								'New enrollments per day',
								'wpinterface-lms'
							) }
							points={ data.enrolled }
							format={ number }
						/>
					</div>
					<section
						className="publms-overview__top"
						aria-labelledby="publms-top-title"
					>
						<h2
							id="publms-top-title"
							className="publms-chart__title"
						>
							{ __(
								'Top courses this period',
								'wpinterface-lms'
							) }
						</h2>
						{ data.courses.length === 0 ? (
							<p className="publms-muted">
								{ __(
									'No enrollments in this period yet.',
									'wpinterface-lms'
								) }
							</p>
						) : (
							<table className="widefat striped">
								<thead>
									<tr>
										<th scope="col">
											{ __(
												'Course',
												'wpinterface-lms'
											) }
										</th>
										<th scope="col">
											{ __(
												'New enrollments',
												'wpinterface-lms'
											) }
										</th>
										<th scope="col">
											{ __( 'Sales', 'wpinterface-lms' ) }
										</th>
									</tr>
								</thead>
								<tbody>
									{ data.courses.map( ( c ) => (
										<tr key={ c.id }>
											<td>{ c.title }</td>
											<td>{ number( c.enrolled ) }</td>
											<td>{ c.revenue }</td>
										</tr>
									) ) }
								</tbody>
							</table>
						) }
					</section>
				</>
			) }
		</div>
	);
}
