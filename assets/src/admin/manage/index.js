/**
 * The staff screens (plan A1, A2, A4): one bundle, one screen per page.
 */
import { createRoot } from '@wordpress/element';

import './manage.scss';
import { Students, Enrollments } from './people';
import { Grading } from './grading';
import { Questions, Reviews, Instructors } from './community';
import { Tools, Setup } from './tools';
import { Orders, Coupons, Payments } from './commerce';
import { Announcements } from './announcements';
import { Certificates } from './certificates';
import { Emails } from './emails';
import { Overview } from './overview';

export const SCREENS = {
	overview: Overview,
	students: Students,
	enrollments: Enrollments,
	grading: Grading,
	questions: Questions,
	reviews: Reviews,
	instructors: Instructors,
	announcements: Announcements,
	certificates: Certificates,
	emails: Emails,
	orders: Orders,
	coupons: Coupons,
	payments: Payments,
	tools: Tools,
	setup: Setup,
};

const node = document.getElementById( 'publms-manage' );
if ( node ) {
	const Screen = SCREENS[ node.dataset.screen ];
	if ( Screen ) {
		createRoot( node ).render( <Screen /> );
	}
}
