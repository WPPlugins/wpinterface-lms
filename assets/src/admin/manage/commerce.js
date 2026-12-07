/**
 * LMS → Orders, LMS → Coupons and LMS → Payments (ADR 0001).
 */
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addAction, applyFilters, removeAction } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { DataViews } from '@wordpress/dataviews';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	FormTokenField,
	Modal,
	SelectControl,
	Spinner,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';

import { siteDate } from '../labels';
import { confirmAction } from './confirm';
import {
	NS,
	boot,
	NoticeBar,
	Person,
	act,
	filterValue,
	pages,
	useCollection,
	useCourseElements,
} from './shared';

export const ORDER_STATUS = {
	pending: __( 'Pending payment', 'wpinterface-lms' ),
	'on-hold': __( 'On hold', 'wpinterface-lms' ),
	completed: __( 'Paid', 'wpinterface-lms' ),
	failed: __( 'Failed', 'wpinterface-lms' ),
	cancelled: __( 'Cancelled', 'wpinterface-lms' ),
	refunded: __( 'Refunded', 'wpinterface-lms' ),
	'partially-refunded': __( 'Partly refunded', 'wpinterface-lms' ),
};

const rfc = ( value ) => ( value ? value.replace( 'T', ' ' ) : '' );

function StatusBadge( { status } ) {
	return (
		<span className={ `publms-status publms-status--${ status }` }>
			{ ORDER_STATUS[ status ] || status }
		</span>
	);
}

function RefundForm( { order, onDone } ) {
	const [ amount, setAmount ] = useState( order.refundable );
	const [ reason, setReason ] = useState( '' );
	const [ viaGateway, setViaGateway ] = useState( order.gateway_refund );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const submit = async ( event ) => {
		event.preventDefault();
		if (
			! ( await confirmAction(
				sprintf(
					/* translators: %s: amount. */
					__(
						'Refund %s? This cannot be undone.',
						'wpinterface-lms'
					),
					amount
				)
			) )
		) {
			return;
		}
		setBusy( true );
		const result = await act(
			{
				path: `${ NS }/orders/${ order.id }/refund`,
				method: 'POST',
				data: { amount, reason, gateway: viaGateway },
			},
			setNotice
		);
		setBusy( false );
		if ( result ) {
			onDone( result );
		}
	};
	return (
		<form onSubmit={ submit } className="publms-modal-form">
			<h3 className="publms-order__subhead">
				{ __( 'Refund', 'wpinterface-lms' ) }
			</h3>
			<NoticeBar notice={ notice } onRemove={ () => setNotice( null ) } />
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __( 'Amount', 'wpinterface-lms' ) }
				help={ sprintf(
					/* translators: %s: amount. */
					__(
						'Up to %s. A full refund ends the enrollments this order gave.',
						'wpinterface-lms'
					),
					order.refundable
				) }
				inputMode="decimal"
				value={ amount }
				onChange={ setAmount }
				required
			/>
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __( 'Reason (optional)', 'wpinterface-lms' ) }
				value={ reason }
				onChange={ setReason }
			/>
			{ order.gateway_refund ? (
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ sprintf(
						/* translators: %s: payment method, e.g. Card. */
						__(
							'Send the money back through %s',
							'wpinterface-lms'
						),
						order.gateway
					) }
					help={ __(
						'Untick if you already refunded the buyer yourself; the refund is then only recorded.',
						'wpinterface-lms'
					) }
					checked={ viaGateway }
					onChange={ setViaGateway }
				/>
			) : (
				<p className="publms-muted">
					{ __(
						'Return the money yourself; this records the refund.',
						'wpinterface-lms'
					) }
				</p>
			) }
			<div className="publms-modal-form__actions">
				<Button
					variant="primary"
					isDestructive
					type="submit"
					isBusy={ busy }
					disabled={ busy || ! amount }
				>
					{ __( 'Refund', 'wpinterface-lms' ) }
				</Button>
			</div>
		</form>
	);
}

function OrderDetail( { id, onClose, onChanged } ) {
	const [ order, setOrder ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ refunding, setRefunding ] = useState( false );
	useEffect( () => {
		apiFetch( { path: `${ NS }/orders/${ id }` } )
			.then( setOrder )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	}, [ id ] );
	const run = async ( action, question, success ) => {
		if ( question && ! ( await confirmAction( question ) ) ) {
			return;
		}
		const result = await act(
			{ path: `${ NS }/orders/${ id }/${ action }`, method: 'POST' },
			setNotice,
			success
		);
		if ( result ) {
			setOrder( result );
			onChanged();
		}
	};
	return (
		<Modal
			title={
				order
					? sprintf(
							/* translators: %s: order number. */
							__( 'Order #%s', 'wpinterface-lms' ),
							order.number
						)
					: __( 'Order', 'wpinterface-lms' )
			}
			onRequestClose={ onClose }
			size="large"
		>
			<NoticeBar notice={ notice } onRemove={ () => setNotice( null ) } />
			{ ! order && ! notice && <Spinner /> }
			{ order && (
				<div className="publms-order">
					<div className="publms-order__head">
						<Person item={ order } />
						<StatusBadge status={ order.status } />
						{ order.test && (
							<span className="publms-status">
								{ __( 'Test payment', 'wpinterface-lms' ) }
							</span>
						) }
					</div>
					<table className="widefat striped publms-order__lines">
						<thead>
							<tr>
								<th>{ __( 'Course', 'wpinterface-lms' ) }</th>
								<th>{ __( 'Price', 'wpinterface-lms' ) }</th>
								<th>{ __( 'Discount', 'wpinterface-lms' ) }</th>
								<th>{ __( 'Tax', 'wpinterface-lms' ) }</th>
								<th>{ __( 'Total', 'wpinterface-lms' ) }</th>
							</tr>
						</thead>
						<tbody>
							{ order.items.map( ( item ) => (
								<tr key={ item.course_id }>
									<td>{ item.name }</td>
									<td>{ item.price }</td>
									<td>{ item.discount || '—' }</td>
									<td>{ item.tax || '—' }</td>
									<td>{ item.total }</td>
								</tr>
							) ) }
						</tbody>
					</table>
					<dl className="publms-order__totals">
						<dt>{ __( 'Subtotal', 'wpinterface-lms' ) }</dt>
						<dd>{ order.subtotal }</dd>
						{ order.discount && (
							<>
								<dt>
									{ sprintf(
										/* translators: %s: coupon code. */
										__( 'Coupon %s', 'wpinterface-lms' ),
										order.coupon
									) }
								</dt>
								<dd>−{ order.discount }</dd>
							</>
						) }
						{ order.tax && (
							<>
								<dt>
									{ order.tax_included
										? __(
												'Tax included',
												'wpinterface-lms'
											)
										: __( 'Tax', 'wpinterface-lms' ) }
								</dt>
								<dd>{ order.tax }</dd>
							</>
						) }
						<dt className="is-total">
							{ __( 'Total', 'wpinterface-lms' ) }
						</dt>
						<dd className="is-total">{ order.total }</dd>
						{ order.refunded && (
							<>
								<dt>{ __( 'Refunded', 'wpinterface-lms' ) }</dt>
								<dd>−{ order.refunded }</dd>
							</>
						) }
					</dl>
					<p className="publms-order__meta">
						{ sprintf(
							/* translators: 1: date, 2: payment method. */
							__( 'Placed %1$s · %2$s', 'wpinterface-lms' ),
							siteDate( rfc( order.created_at ) ),
							order.gateway ||
								__( 'No payment needed', 'wpinterface-lms' )
						) }
						{ order.paid_at &&
							' · ' +
								sprintf(
									/* translators: %s: date. */
									__( 'paid %s', 'wpinterface-lms' ),
									siteDate( rfc( order.paid_at ) )
								) }
					</p>
					{ order.transactions.length > 0 && (
						<>
							<h3 className="publms-order__subhead">
								{ __(
									'Payments and refunds',
									'wpinterface-lms'
								) }
							</h3>
							<ul className="publms-order__moves">
								{ order.transactions.map( ( t ) => (
									<li key={ `${ t.type }-${ t.ref }` }>
										<strong>
											{ t.type === 'refund'
												? __(
														'Refund',
														'wpinterface-lms'
													)
												: __(
														'Payment',
														'wpinterface-lms'
													) }
										</strong>{ ' ' }
										{ t.amount } · <code>{ t.ref }</code> ·{ ' ' }
										{ siteDate( rfc( t.created_at ) ) }
									</li>
								) ) }
							</ul>
						</>
					) }
					{ order.notes.length > 0 && (
						<>
							<h3 className="publms-order__subhead">
								{ __( 'Notes', 'wpinterface-lms' ) }
							</h3>
							<ul className="publms-order__notes">
								{ order.notes.map( ( note, i ) => (
									<li key={ i }>{ note }</li>
								) ) }
							</ul>
						</>
					) }
					{ ( order.details || [] ).map( ( group, g ) => (
						<div key={ g }>
							{ group.title && (
								<h3 className="publms-order__subhead">
									{ group.title }
								</h3>
							) }
							<dl className="publms-order__details">
								{ group.rows.map( ( row, i ) => (
									<div key={ i }>
										<dt>{ row.label }</dt>
										<dd>{ row.value }</dd>
									</div>
								) ) }
							</dl>
						</div>
					) ) }
					{ order.links?.length > 0 && (
						<p className="publms-order__links">
							{ order.links.map( ( link ) => (
								<Button
									key={ link.url }
									variant="link"
									href={ link.url }
									target="_blank"
								>
									{ link.label }
								</Button>
							) ) }
						</p>
					) }
					<div className="publms-modal-form__actions">
						{ order.can_complete && (
							<Button
								variant="primary"
								onClick={ () =>
									run(
										'complete',
										__(
											'Mark this order paid and enroll the buyer?',
											'wpinterface-lms'
										),
										__(
											'Order marked paid. The buyer is enrolled.',
											'wpinterface-lms'
										)
									)
								}
							>
								{ __( 'Mark paid', 'wpinterface-lms' ) }
							</Button>
						) }
						{ order.can_cancel && (
							<Button
								variant="secondary"
								onClick={ () =>
									run(
										'cancel',
										__(
											'Cancel this unpaid order?',
											'wpinterface-lms'
										),
										__(
											'Order cancelled.',
											'wpinterface-lms'
										)
									)
								}
							>
								{ __( 'Cancel order', 'wpinterface-lms' ) }
							</Button>
						) }
						{ order.can_refund && ! refunding && (
							<Button
								variant="secondary"
								isDestructive
								onClick={ () => setRefunding( true ) }
							>
								{ __( 'Refund…', 'wpinterface-lms' ) }
							</Button>
						) }
						<Button variant="tertiary" href={ order.student_url }>
							{ __( 'See their enrollments', 'wpinterface-lms' ) }
						</Button>
					</div>
					{ refunding && (
						<RefundForm
							order={ order }
							onDone={ ( next ) => {
								setOrder( next );
								setRefunding( false );
								setNotice( {
									status: 'success',
									text: __(
										'Refund recorded.',
										'wpinterface-lms'
									),
								} );
								onChanged();
							} }
						/>
					) }
				</div>
			) }
		</Modal>
	);
}

export function Orders() {
	const params = new URLSearchParams( window.location.search );
	const [ open, setOpen ] = useState(
		params.get( 'order' ) ? Number( params.get( 'order' ) ) : null
	);
	const [ view, setView ] = useState( {
		type: 'table',
		search: '',
		filters: [],
		page: 1,
		perPage: 20,
		fields: [
			'name',
			'status',
			'courses',
			'total',
			'gateway',
			'created_at',
		],
		titleField: 'number',
		layout: {},
	} );
	const { data, total, isLoading, error, reload } = useCollection(
		'/orders',
		view,
		( v ) => ( { status: filterValue( v, 'status' ) } )
	);
	const fields = [
		{
			id: 'number',
			label: __( 'Order', 'wpinterface-lms' ),
			enableHiding: false,
			enableSorting: false,
			getValue: ( { item } ) => item.number,
			render: ( { item } ) => (
				<Button variant="link" onClick={ () => setOpen( item.id ) }>
					#{ item.number }
				</Button>
			),
		},
		{
			id: 'name',
			label: __( 'Buyer', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.name,
			render: ( { item } ) => <Person item={ item } />,
		},
		{
			id: 'status',
			label: __( 'Status', 'wpinterface-lms' ),
			elements: Object.entries( ORDER_STATUS ).map(
				( [ value, label ] ) => ( { value, label } )
			),
			filterBy: { operators: [ 'is' ] },
			enableSorting: false,
			getValue: ( { item } ) => item.status,
			render: ( { item } ) => <StatusBadge status={ item.status } />,
		},
		{
			id: 'courses',
			label: __( 'Courses', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.courses,
			render: ( { item } ) => (
				<span className="publms-clip">{ item.courses }</span>
			),
		},
		{
			id: 'total',
			label: __( 'Total', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.total,
		},
		{
			id: 'gateway',
			label: __( 'Paid with', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.gateway,
			render: ( { item } ) =>
				item.test
					? sprintf(
							/* translators: %s: payment method. */
							__( '%s (test)', 'wpinterface-lms' ),
							item.gateway
						)
					: item.gateway || '—',
		},
		{
			id: 'created_at',
			label: __( 'Date', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.created_at,
			render: ( { item } ) => siteDate( rfc( item.created_at ) ),
		},
	];
	const actions = [
		{
			id: 'view',
			label: __( 'View', 'wpinterface-lms' ),
			isPrimary: true,
			callback: ( items ) => setOpen( items[ 0 ].id ),
		},
	];
	return (
		<div className="publms-manage-app">
			<NoticeBar
				notice={ error && { status: 'error', text: error } }
				onRemove={ () => {} }
			/>
			<DataViews
				data={ data }
				fields={ fields }
				view={ view }
				onChangeView={ setView }
				actions={ actions }
				isLoading={ isLoading }
				paginationInfo={ pages( total, view.perPage ) }
				defaultLayouts={ { table: {} } }
				getItemId={ ( item ) => String( item.id ) }
			/>
			{ ! isLoading && total === 0 && ! view.search && (
				<p className="publms-manage-app__empty">
					{ __(
						'No orders yet. Set a course to Paid in the course builder, turn on a payment method under Payments, and orders appear here.',
						'wpinterface-lms'
					) }
				</p>
			) }
			{ open && (
				<OrderDetail
					id={ open }
					onClose={ () => setOpen( null ) }
					onChanged={ reload }
				/>
			) }
		</div>
	);
}

const EMPTY_COUPON = {
	code: '',
	type: 'percent',
	amount: '',
	course_ids: [],
	min_subtotal: '',
	usage_limit: 0,
	per_user_limit: 0,
	starts_at: '',
	expires_at: '',
	status: 'active',
};

function CouponForm( { coupon, courses, onClose, onDone } ) {
	const [ value, setValue ] = useState( { ...EMPTY_COUPON, ...coupon } );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const set = ( key ) => ( next ) => setValue( { ...value, [ key ]: next } );
	const byId = Object.fromEntries(
		courses.map( ( c ) => [ c.value, c.label ] )
	);
	const byLabel = Object.fromEntries(
		courses.map( ( c ) => [ c.label, c.value ] )
	);
	const submit = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		const result = await act(
			{
				path: coupon?.id
					? `${ NS }/coupons/${ coupon.id }`
					: `${ NS }/coupons`,
				method: coupon?.id ? 'PUT' : 'POST',
				data: value,
			},
			setNotice
		);
		setBusy( false );
		if ( result ) {
			onDone();
		}
	};
	return (
		<Modal
			title={
				coupon?.id
					? __( 'Edit coupon', 'wpinterface-lms' )
					: __( 'New coupon', 'wpinterface-lms' )
			}
			onRequestClose={ onClose }
		>
			<form onSubmit={ submit } className="publms-modal-form">
				<NoticeBar
					notice={ notice }
					onRemove={ () => setNotice( null ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Code', 'wpinterface-lms' ) }
					help={ __(
						'What buyers type. Letters, digits, dashes and underscores; not case sensitive.',
						'wpinterface-lms'
					) }
					value={ value.code }
					onChange={ ( next ) => set( 'code' )( next.toUpperCase() ) }
					required
				/>
				<div className="publms-form-row">
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Discount', 'wpinterface-lms' ) }
						value={ value.type }
						options={ [
							{
								value: 'percent',
								label: __( 'Percentage', 'wpinterface-lms' ),
							},
							{
								value: 'fixed',
								label: __( 'Fixed amount', 'wpinterface-lms' ),
							},
						] }
						onChange={ set( 'type' ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={
							value.type === 'percent'
								? __( 'Percent off', 'wpinterface-lms' )
								: __( 'Amount off', 'wpinterface-lms' )
						}
						inputMode="decimal"
						value={ value.amount }
						onChange={ set( 'amount' ) }
						required
					/>
				</div>
				<FormTokenField
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __(
						'Only for these courses (empty: any course)',
						'wpinterface-lms'
					) }
					value={ value.course_ids
						.map( ( id ) => byId[ id ] )
						.filter( Boolean ) }
					suggestions={ courses.map( ( c ) => c.label ) }
					onChange={ ( labels ) =>
						set( 'course_ids' )(
							labels
								.map( ( label ) => byLabel[ label ] )
								.filter( Boolean )
						)
					}
					__experimentalExpandOnFocus
				/>
				<div className="publms-form-row">
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Minimum order', 'wpinterface-lms' ) }
						inputMode="decimal"
						value={ value.min_subtotal }
						onChange={ set( 'min_subtotal' ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						min={ 0 }
						label={ __(
							'Uses in all (0: no limit)',
							'wpinterface-lms'
						) }
						value={ value.usage_limit }
						onChange={ set( 'usage_limit' ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						min={ 0 }
						label={ __(
							'Uses per buyer (0: no limit)',
							'wpinterface-lms'
						) }
						value={ value.per_user_limit }
						onChange={ set( 'per_user_limit' ) }
					/>
				</div>
				<div className="publms-form-row">
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="date"
						label={ __( 'Starts', 'wpinterface-lms' ) }
						value={ value.starts_at }
						onChange={ set( 'starts_at' ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="date"
						label={ __( 'Ends', 'wpinterface-lms' ) }
						value={ value.expires_at }
						onChange={ set( 'expires_at' ) }
					/>
				</div>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Buyers can use this code',
						'wpinterface-lms'
					) }
					checked={ value.status === 'active' }
					onChange={ ( on ) =>
						set( 'status' )( on ? 'active' : 'disabled' )
					}
				/>
				<div className="publms-modal-form__actions">
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy || ! value.code || ! value.amount }
					>
						{ coupon?.id
							? __( 'Save coupon', 'wpinterface-lms' )
							: __( 'Create coupon', 'wpinterface-lms' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}

export function Coupons() {
	const courses = useCourseElements();
	const [ view, setView ] = useState( {
		type: 'table',
		search: '',
		filters: [],
		page: 1,
		perPage: 20,
		fields: [ 'amount_label', 'courses', 'used', 'expires_at', 'status' ],
		titleField: 'code',
		layout: {},
	} );
	const [ notice, setNotice ] = useState( null );
	const [ editing, setEditing ] = useState( null );
	const { data, total, isLoading, error, reload } = useCollection(
		'/coupons',
		view
	);
	const fields = [
		{
			id: 'code',
			label: __( 'Code', 'wpinterface-lms' ),
			enableHiding: false,
			enableSorting: false,
			getValue: ( { item } ) => item.code,
			render: ( { item } ) => (
				<Button variant="link" onClick={ () => setEditing( item ) }>
					<code>{ item.code }</code>
				</Button>
			),
		},
		{
			id: 'amount_label',
			label: __( 'Discount', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.amount_label,
		},
		{
			id: 'courses',
			label: __( 'Courses', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.courses.join( ', ' ),
			render: ( { item } ) =>
				item.courses.length
					? item.courses.join( ', ' )
					: __( 'Any course', 'wpinterface-lms' ),
		},
		{
			id: 'used',
			label: __( 'Used', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.used,
			render: ( { item } ) =>
				item.usage_limit
					? `${ item.used } / ${ item.usage_limit }`
					: String( item.used ),
		},
		{
			id: 'expires_at',
			label: __( 'Ends', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.expires_at,
			render: ( { item } ) => item.expires_at || '—',
		},
		{
			id: 'status',
			label: __( 'Status', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.status,
			render: ( { item } ) =>
				item.status === 'active'
					? __( 'Active', 'wpinterface-lms' )
					: __( 'Off', 'wpinterface-lms' ),
		},
	];
	const actions = [
		{
			id: 'edit',
			label: __( 'Edit', 'wpinterface-lms' ),
			isPrimary: true,
			callback: ( items ) => setEditing( items[ 0 ] ),
		},
		{
			id: 'delete',
			label: __( 'Delete', 'wpinterface-lms' ),
			isDestructive: true,
			supportsBulk: true,
			callback: async ( items ) => {
				if (
					! ( await confirmAction(
						__(
							'Delete the selected coupons? Orders that used them keep their discount.',
							'wpinterface-lms'
						)
					) )
				) {
					return;
				}
				for ( const item of items ) {
					await act(
						{
							path: `${ NS }/coupons/${ item.id }`,
							method: 'DELETE',
						},
						setNotice
					);
				}
				reload();
			},
		},
	];
	return (
		<div className="publms-manage-app">
			<div className="publms-manage-app__bar">
				<Button variant="primary" onClick={ () => setEditing( {} ) }>
					{ __( 'New coupon', 'wpinterface-lms' ) }
				</Button>
			</div>
			<NoticeBar
				notice={
					notice || ( error && { status: 'error', text: error } )
				}
				onRemove={ () => setNotice( null ) }
			/>
			<DataViews
				data={ data }
				fields={ fields }
				view={ view }
				onChangeView={ setView }
				actions={ actions }
				isLoading={ isLoading }
				paginationInfo={ pages( total, view.perPage ) }
				defaultLayouts={ { table: {} } }
				getItemId={ ( item ) => String( item.id ) }
			/>
			{ editing && (
				<CouponForm
					coupon={ editing }
					courses={ courses }
					onClose={ () => setEditing( null ) }
					onDone={ () => {
						setEditing( null );
						setNotice( {
							status: 'success',
							text: __( 'Coupon saved.', 'wpinterface-lms' ),
						} );
						reload();
					} }
				/>
			) }
		</div>
	);
}

const STORE_LABELS = {
	currency: __( 'Currency', 'wpinterface-lms' ),
	currency_position: __( 'Currency symbol', 'wpinterface-lms' ),
	thousands_separator: __( 'Thousands separator', 'wpinterface-lms' ),
	decimal_separator: __( 'Decimal separator', 'wpinterface-lms' ),
	tax_enabled: __( 'Charge tax', 'wpinterface-lms' ),
	prices_include_tax: __(
		'Prices I enter already include tax',
		'wpinterface-lms'
	),
	tax_label: __(
		'Name of the tax on receipts (e.g. VAT, GST)',
		'wpinterface-lms'
	),
	tax_rate: __( 'Tax rate (%)', 'wpinterface-lms' ),
	tax_rates: __( 'Rates by country', 'wpinterface-lms' ),
	guest_checkout: __(
		'Let visitors buy without an account first (one is made for them)',
		'wpinterface-lms'
	),
	order_email: __(
		'Send new-order emails to (empty: the site’s admin email)',
		'wpinterface-lms'
	),
};

const POSITION_LABELS = {
	left: __( 'Before the amount: $99', 'wpinterface-lms' ),
	right: __( 'After the amount: 99$', 'wpinterface-lms' ),
	left_space: __( 'Before, with a space: $ 99', 'wpinterface-lms' ),
	right_space: __( 'After, with a space: 99 $', 'wpinterface-lms' ),
};

const TAX_FIELDS = [
	'prices_include_tax',
	'tax_label',
	'tax_rate',
	'tax_rates',
];

function StoreSettings() {
	const [ state, setState ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	useEffect( () => {
		apiFetch( { path: `${ NS }/settings` } )
			.then( setState )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	}, [] );
	if ( ! state ) {
		return notice ? (
			<NoticeBar notice={ notice } onRemove={ () => setNotice( null ) } />
		) : (
			<Spinner />
		);
	}
	const values = state.values.store || {};
	const schema = state.fields.store || {};
	const set = ( key, next ) =>
		setState( {
			...state,
			values: { ...state.values, store: { ...values, [ key ]: next } },
		} );
	const save = async () => {
		setBusy( true );
		const result = await act(
			{
				path: `${ NS }/settings`,
				method: 'PUT',
				data: { values: { store: values } },
			},
			setNotice,
			__( 'Store settings saved.', 'wpinterface-lms' )
		);
		setBusy( false );
		if ( result ) {
			setState( result );
		}
	};
	const control = ( key ) => {
		const field = schema[ key ];
		if ( ! field ) {
			return null;
		}
		if ( TAX_FIELDS.includes( key ) && ! values.tax_enabled ) {
			return null;
		}
		const props = {
			key,
			label: STORE_LABELS[ key ] || key,
			__nextHasNoMarginBottom: true,
		};
		if ( field.type === 'boolean' ) {
			return (
				<ToggleControl
					{ ...props }
					checked={ !! values[ key ] }
					onChange={ ( next ) => set( key, next ) }
				/>
			);
		}
		if ( field.type === 'select' ) {
			return (
				<SelectControl
					{ ...props }
					__next40pxDefaultSize
					value={ values[ key ] }
					options={ ( field.choices || [] ).map( ( choice ) => ( {
						value: choice,
						label: POSITION_LABELS[ choice ] || choice,
					} ) ) }
					onChange={ ( next ) => set( key, next ) }
				/>
			);
		}
		if ( key === 'tax_rates' ) {
			return (
				<TextareaControl
					{ ...props }
					rows={ 4 }
					help={ __(
						'One country per line: its two-letter code and rate, e.g. “DE 19”. Buyers elsewhere pay the rate above. Buyers pick their country at checkout.',
						'wpinterface-lms'
					) }
					value={ values[ key ] || '' }
					onChange={ ( next ) => set( key, next ) }
				/>
			);
		}
		return (
			<TextControl
				{ ...props }
				__next40pxDefaultSize
				type={ field.type === 'email' ? 'email' : 'text' }
				value={ values[ key ] ?? '' }
				onChange={ ( next ) => set( key, next ) }
			/>
		);
	};
	return (
		<Card className="publms-payments__card">
			<CardHeader>
				<h2>{ __( 'Prices and tax', 'wpinterface-lms' ) }</h2>
			</CardHeader>
			<CardBody className="publms-payments__fields">
				<NoticeBar
					notice={ notice }
					onRemove={ () => setNotice( null ) }
				/>
				<div className="publms-form-row">
					{ [
						'currency',
						'currency_position',
						'thousands_separator',
						'decimal_separator',
					].map( control ) }
				</div>
				{ [
					'tax_enabled',
					'prices_include_tax',
					'tax_label',
					'tax_rate',
					'tax_rates',
					'guest_checkout',
					'order_email',
				].map( control ) }
				<div>
					<Button variant="primary" isBusy={ busy } onClick={ save }>
						{ __( 'Save', 'wpinterface-lms' ) }
					</Button>
				</div>
			</CardBody>
		</Card>
	);
}

function GatewayCard( { gateway, onSaved } ) {
	const initial = Object.fromEntries(
		gateway.fields.map( ( f ) => [
			f.id,
			f.type === 'secret' ? '' : f.value,
		] )
	);
	const [ values, setValues ] = useState( initial );
	const [ cleared, setCleared ] = useState( [] );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const enabled = !! values.enabled;
	const save = async () => {
		const data = {};
		gateway.fields.forEach( ( f ) => {
			if ( f.type === 'secret' ) {
				if ( cleared.includes( f.id ) ) {
					data[ f.id ] = null;
				} else if ( values[ f.id ] ) {
					data[ f.id ] = values[ f.id ];
				}
			} else {
				data[ f.id ] = values[ f.id ];
			}
		} );
		setBusy( true );
		const result = await act(
			{
				path: `${ NS }/payments/gateways/${ gateway.id }`,
				method: 'PUT',
				data: { values: data },
			},
			setNotice,
			__( 'Saved.', 'wpinterface-lms' )
		);
		setBusy( false );
		if ( result ) {
			setCleared( [] );
			onSaved( result );
		}
	};
	const mode = values.mode || 'test';
	return (
		<Card className="publms-payments__card">
			<CardHeader>
				<h2>{ gateway.name || gateway.title }</h2>
				<span
					className={ `publms-status ${
						gateway.available ? 'publms-status--completed' : ''
					}` }
				>
					{ gateway.available
						? __( 'Taking payments', 'wpinterface-lms' )
						: __( 'Off', 'wpinterface-lms' ) }
				</span>
			</CardHeader>
			<CardBody className="publms-payments__fields">
				<NoticeBar
					notice={ notice }
					onRemove={ () => setNotice( null ) }
				/>
				{ gateway.fields.map( ( field ) => {
					if ( field.id !== 'enabled' && ! enabled ) {
						return null;
					}
					// Keys of the other mode stay out of the way.
					const other = mode === 'live' ? 'test_' : 'live_';
					if ( field.id.startsWith( other ) ) {
						return null;
					}
					const props = {
						key: field.id,
						label: field.label,
						help: field.help,
						__nextHasNoMarginBottom: true,
					};
					switch ( field.type ) {
						case 'toggle':
							return (
								<ToggleControl
									{ ...props }
									checked={ !! values[ field.id ] }
									onChange={ ( next ) =>
										setValues( {
											...values,
											[ field.id ]: next,
										} )
									}
								/>
							);
						case 'select':
							return (
								<SelectControl
									{ ...props }
									__next40pxDefaultSize
									value={ values[ field.id ] }
									options={ Object.entries(
										field.choices || {}
									).map( ( [ value, label ] ) => ( {
										value,
										label,
									} ) ) }
									onChange={ ( next ) =>
										setValues( {
											...values,
											[ field.id ]: next,
										} )
									}
								/>
							);
						case 'textarea':
							return (
								<TextareaControl
									{ ...props }
									rows={ 4 }
									value={ values[ field.id ] || '' }
									onChange={ ( next ) =>
										setValues( {
											...values,
											[ field.id ]: next,
										} )
									}
								/>
							);
						case 'secret': {
							const isSet =
								field.value?.set &&
								! cleared.includes( field.id );
							return (
								<div
									key={ field.id }
									className="publms-secret-field"
								>
									<TextControl
										{ ...props }
										__next40pxDefaultSize
										type="password"
										autoComplete="off"
										placeholder={
											isSet
												? sprintf(
														/* translators: %s: last characters of the key. */
														__(
															'Saved (%s). Type to replace.',
															'wpinterface-lms'
														),
														field.value.hint
													)
												: __(
														'Not set',
														'wpinterface-lms'
													)
										}
										value={ values[ field.id ] || '' }
										onChange={ ( next ) =>
											setValues( {
												...values,
												[ field.id ]: next,
											} )
										}
									/>
									{ isSet && (
										<Button
											variant="link"
											isDestructive
											onClick={ () =>
												setCleared( [
													...cleared,
													field.id,
												] )
											}
										>
											{ __(
												'Remove saved key',
												'wpinterface-lms'
											) }
										</Button>
									) }
								</div>
							);
						}
						default:
							return (
								<TextControl
									{ ...props }
									__next40pxDefaultSize
									value={ values[ field.id ] || '' }
									onChange={ ( next ) =>
										setValues( {
											...values,
											[ field.id ]: next,
										} )
									}
								/>
							);
					}
				} ) }
				{ enabled && gateway.webhook && (
					<div className="publms-payments__webhook">
						<p>
							<strong>
								{ __( 'Webhook address', 'wpinterface-lms' ) }
							</strong>
						</p>
						<code>{ gateway.webhook }</code>
						<p className="publms-muted">
							{ __(
								'Add this address in the payment service’s dashboard so payments and refunds made there reach your site even if a buyer closes the tab.',
								'wpinterface-lms'
							) }
						</p>
					</div>
				) }
				<div>
					<Button variant="primary" isBusy={ busy } onClick={ save }>
						{ __( 'Save', 'wpinterface-lms' ) }
					</Button>
				</div>
			</CardBody>
		</Card>
	);
}

/**
 * Panels other code adds below the payment methods, through the publms.payments.panels filter: a
 * list of { id, render }. Redrawn when a panel registers after the screen first drew.
 *
 * @return {Array} Panels.
 */
function usePaymentPanels() {
	const [ , setTick ] = useState( 0 );
	useEffect( () => {
		const ns = 'wpinterface-lms/payments';
		addAction( 'hookAdded', ns, ( name ) => {
			if ( name === 'publms.payments.panels' ) {
				setTick( ( tick ) => tick + 1 );
			}
		} );
		return () => removeAction( 'hookAdded', ns );
	}, [] );
	const panels = applyFilters( 'publms.payments.panels', [] );
	return Array.isArray( panels ) ? panels : [];
}

export function Payments() {
	const [ state, setState ] = useState( null );
	const [ error, setError ] = useState( null );
	const panels = usePaymentPanels();
	useEffect( () => {
		apiFetch( { path: `${ NS }/payments/gateways` } )
			.then( setState )
			.catch( ( e ) => setError( e.message ) );
	}, [] );
	return (
		<div className="publms-payments">
			<NoticeBar
				notice={ error && { status: 'error', text: error } }
				onRemove={ () => setError( null ) }
			/>
			<p className="publms-payments__intro">
				{ __(
					'Set a course to Paid in the course builder to sell it here. Card and PayPal buyers pay on Stripe’s or PayPal’s own page; this site never sees card numbers.',
					'wpinterface-lms'
				) }{ ' ' }
				<a href={ boot.urls?.orders }>
					{ __( 'See orders', 'wpinterface-lms' ) }
				</a>
			</p>
			<div className="publms-payments__grid">
				<StoreSettings />
				{ ! state && ! error && <Spinner /> }
				{ state &&
					state.gateways.map( ( gateway ) => (
						<GatewayCard
							key={ `${ gateway.id }-${ JSON.stringify(
								gateway.fields.map( ( f ) => f.value )
							) }` }
							gateway={ gateway }
							onSaved={ setState }
						/>
					) ) }
			</div>
			{ panels.length > 0 && (
				<div className="publms-payments__more">
					{ panels.map( ( panel ) => (
						<div key={ panel.id }>{ panel.render() }</div>
					) ) }
				</div>
			) }
		</div>
	);
}
