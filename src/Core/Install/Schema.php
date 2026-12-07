<?php
/**
 * Custom table definitions.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Core\Install;

use PublicLMS\Core\Edition\Edition;

defined( 'ABSPATH' ) || exit;

/**
 * Tables from docs/DEVELOPMENT-PLAN.md Section 5.3. Each belongs to the lowest edition that uses
 * it. Authored content (courses, sections, lessons, quizzes, assignments) lives in post types;
 * everything a student does lives here.
 */
final class Schema {

	/**
	 * Full table name.
	 *
	 * @param string $name Short name without prefixes, e.g. "enrollments".
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'publms_' . $name;
	}

	/**
	 * Table definitions: edition and column/index SQL in dbDelta format.
	 *
	 * @return array<string, array{edition: string, columns: string}>
	 */
	public function definitions(): array {
		return array(
			// One row per user and course. source says how they got in (free, manual, woocommerce,
			// edd; Pro adds order, subscription, group, gift) and source_id points at the order,
			// subscription or group. progress_cached is the percentage the learning area shows
			// without counting progress rows.
			'enrollments'     => array(
				'edition' => Edition::LITE,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
course_id bigint(20) unsigned NOT NULL,
status varchar(20) NOT NULL DEFAULT 'active',
source varchar(20) NOT NULL DEFAULT 'free',
source_id bigint(20) unsigned NOT NULL DEFAULT 0,
progress_cached tinyint(3) unsigned NOT NULL DEFAULT 0,
enrolled_at datetime NOT NULL,
completed_at datetime NULL DEFAULT NULL,
expires_at datetime NULL DEFAULT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY user_course (user_id,course_id),
KEY course_status (course_id,status),
KEY user_status (user_id,status),
KEY source (source,source_id),
KEY expires_at (expires_at)",
			),
			// One row per enrollment and curriculum item the student touched. item_type is
			// lesson, quiz or assignment; data holds the video position, watch time and the like.
			'progress'        => array(
				'edition' => Edition::LITE,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
enrollment_id bigint(20) unsigned NOT NULL,
user_id bigint(20) unsigned NOT NULL,
course_id bigint(20) unsigned NOT NULL,
item_id bigint(20) unsigned NOT NULL,
item_type varchar(20) NOT NULL DEFAULT 'lesson',
status varchar(20) NOT NULL DEFAULT 'started',
started_at datetime NOT NULL,
completed_at datetime NULL DEFAULT NULL,
data text NULL,
PRIMARY KEY  (id),
UNIQUE KEY enrollment_item (enrollment_id,item_id),
KEY user_course (user_id,course_id),
KEY item (item_id,status)",
			),
			// Quiz questions. options and answer are JSON whose shape depends on type; sort_order
			// orders them in the quiz; bank_id (Pro) links a question bank's copy to its source.
			'questions'       => array(
				'edition' => Edition::LITE,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
quiz_id bigint(20) unsigned NOT NULL,
type varchar(30) NOT NULL DEFAULT 'single_choice',
title text NOT NULL,
content longtext NULL,
options longtext NULL,
answer longtext NULL,
points decimal(8,2) NOT NULL DEFAULT 1,
sort_order int(10) unsigned NOT NULL DEFAULT 0,
explanation text NULL,
bank_id bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY quiz_order (quiz_id,sort_order),
KEY bank_id (bank_id)",
			),
			// One row per attempt at a quiz; answers are in attempt_answers.
			'quiz_attempts'   => array(
				'edition' => Edition::LITE,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
quiz_id bigint(20) unsigned NOT NULL,
course_id bigint(20) unsigned NOT NULL,
attempt_no smallint(5) unsigned NOT NULL DEFAULT 1,
status varchar(20) NOT NULL DEFAULT 'started',
started_at datetime NOT NULL,
submitted_at datetime NULL DEFAULT NULL,
graded_at datetime NULL DEFAULT NULL,
score decimal(8,2) NOT NULL DEFAULT 0,
max_score decimal(8,2) NOT NULL DEFAULT 0,
passed tinyint(1) unsigned NOT NULL DEFAULT 0,
time_spent int(10) unsigned NOT NULL DEFAULT 0,
data text NULL,
PRIMARY KEY  (id),
KEY user_quiz (user_id,quiz_id),
KEY quiz_status (quiz_id,status),
KEY course_id (course_id),
KEY submitted_at (submitted_at)",
			),
			// One row per question answered in an attempt.
			'attempt_answers' => array(
				'edition' => Edition::LITE,
				'columns' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
attempt_id bigint(20) unsigned NOT NULL,
question_id bigint(20) unsigned NOT NULL,
answer longtext NULL,
is_correct tinyint(1) NULL DEFAULT NULL,
points_awarded decimal(8,2) NOT NULL DEFAULT 0,
feedback text NULL,
PRIMARY KEY  (id),
UNIQUE KEY attempt_question (attempt_id,question_id),
KEY question_id (question_id)',
			),
			// Assignment submissions and their grades.
			'submissions'     => array(
				'edition' => Edition::LITE,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
assignment_id bigint(20) unsigned NOT NULL,
course_id bigint(20) unsigned NOT NULL,
status varchar(20) NOT NULL DEFAULT 'submitted',
content longtext NULL,
attachments text NULL,
submitted_at datetime NOT NULL,
graded_at datetime NULL DEFAULT NULL,
grade decimal(8,2) NULL DEFAULT NULL,
feedback text NULL,
grader_id bigint(20) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
KEY user_assignment (user_id,assignment_id),
KEY assignment_status (assignment_id,status),
KEY course_id (course_id)",
			),
			// Append-only log of what students do (enrolled, started, completed, passed...), pruned
			// by the retention setting. Reports and the instructor dashboard read it.
			'activity'        => array(
				'edition' => Edition::LITE,
				'columns' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
course_id bigint(20) unsigned NOT NULL DEFAULT 0,
item_id bigint(20) unsigned NOT NULL DEFAULT 0,
type varchar(30) NOT NULL,
data text NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY user_created (user_id,created_at),
KEY course_type (course_id,type),
KEY created_at (created_at)',
			),
			// Issued certificates; code is the public verification code. expires_at is set when the
			// course's certificates expire (Pro, plan C3); a renewal replaces the code in place.
			'certificates'    => array(
				'edition' => Edition::LITE,
				'columns' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
course_id bigint(20) unsigned NOT NULL,
template_id bigint(20) unsigned NOT NULL DEFAULT 0,
code varchar(40) NOT NULL,
issued_at datetime NOT NULL,
expires_at datetime NULL DEFAULT NULL,
data text NULL,
PRIMARY KEY  (id),
UNIQUE KEY code (code),
UNIQUE KEY user_course (user_id,course_id),
KEY expires_at (expires_at)',
			),
			// In-app notifications.
			'notifications'   => array(
				'edition' => Edition::LITE,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
type varchar(30) NOT NULL,
title text NOT NULL,
body text NULL,
link varchar(2000) NOT NULL DEFAULT '',
read_at datetime NULL DEFAULT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY user_read (user_id,read_at),
KEY created_at (created_at)",
			),
			// Named pools of questions (plan B12); their questions sit in the questions table with
			// quiz_id 0 and bank_id set. Pro-only until 0.4.0, free since.
			'question_banks'  => array(
				'edition' => Edition::LITE,
				'columns' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(200) NOT NULL,
description text NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY name (name)',
			),
			// A student's private note and bookmark on an item (plan L9). One row per user and
			// item; a bookmark without a note is a row with empty content.
			'notes'           => array(
				'edition' => Edition::LITE,
				'columns' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
course_id bigint(20) unsigned NOT NULL,
item_id bigint(20) unsigned NOT NULL,
content longtext NULL,
bookmarked tinyint(1) unsigned NOT NULL DEFAULT 0,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY user_item (user_id,item_id),
KEY user_updated (user_id,updated_at),
KEY course_id (course_id)',
			),
			// Course announcements by staff (plan L9), shown to enrolled students.
			'announcements'   => array(
				'edition' => Edition::LITE,
				'columns' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
course_id bigint(20) unsigned NOT NULL,
author_id bigint(20) unsigned NOT NULL,
title varchar(255) NOT NULL,
content longtext NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY course_created (course_id,created_at)',
			),
			// Native checkout (ADR 0001). Amounts are integers in the currency's minor unit.
			// order_key is the unguessable reference in receipt links; gateway_ref is the
			// payment service's id for the checkout (a Stripe session, a PayPal order).
			'orders'          => array(
				'edition' => Edition::LITE,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
order_key varchar(40) NOT NULL,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'pending',
currency char(3) NOT NULL,
subtotal bigint(20) NOT NULL DEFAULT 0,
discount bigint(20) NOT NULL DEFAULT 0,
tax bigint(20) NOT NULL DEFAULT 0,
total bigint(20) NOT NULL DEFAULT 0,
refunded bigint(20) NOT NULL DEFAULT 0,
prices_include_tax tinyint(1) unsigned NOT NULL DEFAULT 0,
tax_rate int(10) unsigned NOT NULL DEFAULT 0,
country char(2) NOT NULL DEFAULT '',
coupon_code varchar(50) NOT NULL DEFAULT '',
gateway varchar(30) NOT NULL DEFAULT '',
gateway_ref varchar(191) NOT NULL DEFAULT '',
mode varchar(4) NOT NULL DEFAULT 'live',
billing_name varchar(200) NOT NULL DEFAULT '',
billing_email varchar(200) NOT NULL DEFAULT '',
subscription_id bigint(20) unsigned NOT NULL DEFAULT 0,
data text NULL,
note text NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
paid_at datetime NULL DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY order_key (order_key),
KEY user_status (user_id,status),
KEY status_created (status,created_at),
KEY gateway_ref (gateway_ref),
KEY subscription_id (subscription_id)",
			),
			// The courses in an order: the price charged before the discount, then the line's
			// share of the discount and tax, and what it came to.
			'order_items'     => array(
				'edition' => Edition::LITE,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
order_id bigint(20) unsigned NOT NULL,
course_id bigint(20) unsigned NOT NULL,
item_type varchar(20) NOT NULL DEFAULT 'course',
object_id bigint(20) unsigned NOT NULL DEFAULT 0,
name varchar(255) NOT NULL DEFAULT '',
quantity int(10) unsigned NOT NULL DEFAULT 1,
price bigint(20) NOT NULL DEFAULT 0,
discount bigint(20) NOT NULL DEFAULT 0,
tax bigint(20) NOT NULL DEFAULT 0,
total bigint(20) NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
KEY order_id (order_id),
KEY course_id (course_id),
KEY item (item_type,object_id)",
			),
			// Pro (ADR 0004): a student's subscription to a plan. Price, interval and trial are copied
			// from the plan at purchase; gateway_ref is the payment service's subscription id when
			// it bills, '' when the site bills (offline).
			'subscriptions'   => array(
				'edition' => Edition::PRO,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
plan_id bigint(20) unsigned NOT NULL,
status varchar(20) NOT NULL DEFAULT 'pending',
gateway varchar(30) NOT NULL DEFAULT '',
gateway_ref varchar(191) NOT NULL DEFAULT '',
mode varchar(4) NOT NULL DEFAULT 'live',
currency char(3) NOT NULL,
amount bigint(20) NOT NULL DEFAULT 0,
period varchar(10) NOT NULL DEFAULT 'month',
period_count smallint(5) unsigned NOT NULL DEFAULT 1,
renewals int(10) unsigned NOT NULL DEFAULT 0,
renewal_limit int(10) unsigned NOT NULL DEFAULT 0,
trial_end datetime NULL DEFAULT NULL,
period_end datetime NULL DEFAULT NULL,
next_payment datetime NULL DEFAULT NULL,
cancel_at_period_end tinyint(1) unsigned NOT NULL DEFAULT 0,
order_id bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
started_at datetime NULL DEFAULT NULL,
cancelled_at datetime NULL DEFAULT NULL,
ended_at datetime NULL DEFAULT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY user_status (user_id,status),
KEY plan_status (plan_id,status),
KEY status_next (status,next_payment),
KEY gateway_ref (gateway,gateway_ref)",
			),
			// Pro (ADR 0004): a course or bundle bought as a gift. The code is emailed to the
			// recipient and redeemed once, signed in.
			'gifts'           => array(
				'edition' => Edition::PRO,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
code varchar(32) NOT NULL,
order_id bigint(20) unsigned NOT NULL,
item_type varchar(20) NOT NULL DEFAULT 'course',
object_id bigint(20) unsigned NOT NULL,
buyer_id bigint(20) unsigned NOT NULL DEFAULT 0,
recipient_name varchar(200) NOT NULL DEFAULT '',
recipient_email varchar(200) NOT NULL,
message text NULL,
status varchar(20) NOT NULL DEFAULT 'sent',
redeemed_by bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
redeemed_at datetime NULL DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY code (code),
KEY order_id (order_id),
KEY recipient_email (recipient_email)",
			),
			// Pro (ADR 0005): groups and cohorts. seats 0 means no limit; course_ids is a JSON
			// list; order_id is the seat purchase that made the group, if any.
			'groups'          => array(
				'edition' => Edition::PRO,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(200) NOT NULL,
owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
seats int(10) unsigned NOT NULL DEFAULT 0,
course_ids text NULL,
order_id bigint(20) unsigned NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'active',
starts_on date NULL DEFAULT NULL,
ends_on date NULL DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY owner_id (owner_id),
KEY order_id (order_id)",
			),
			// Pro (ADR 0005): who is in a group. An invitation has user_id 0, an email and a code
			// until it is accepted.
			'group_members'   => array(
				'edition' => Edition::PRO,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
group_id bigint(20) unsigned NOT NULL,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
email varchar(200) NOT NULL DEFAULT '',
role varchar(20) NOT NULL DEFAULT 'member',
status varchar(20) NOT NULL DEFAULT 'active',
invite_code varchar(32) NOT NULL DEFAULT '',
added_at datetime NOT NULL,
accepted_at datetime NULL DEFAULT NULL,
PRIMARY KEY  (id),
KEY group_user (group_id,user_id),
KEY group_email (group_id,email),
KEY user_id (user_id),
KEY invite_code (invite_code)",
			),
			// Pro (ADR 0006): what an instructor earned from an order line for a course. reversed
			// grows with refunds; available_at ends the holding period.
			'earnings'        => array(
				'edition' => Edition::PRO,
				'columns' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
order_id bigint(20) unsigned NOT NULL,
order_item_id bigint(20) unsigned NOT NULL,
course_id bigint(20) unsigned NOT NULL,
currency char(3) NOT NULL,
base bigint(20) NOT NULL DEFAULT 0,
rate int(10) unsigned NOT NULL DEFAULT 0,
amount bigint(20) NOT NULL DEFAULT 0,
reversed bigint(20) NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
available_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY line_user (order_item_id,course_id,user_id),
KEY user_available (user_id,available_at),
KEY order_id (order_id),
KEY course_id (course_id)',
			),
			// Pro (ADR 0006): an instructor's request to be paid, and how it ended. details is the
			// payout method's details as they were when asked.
			'withdrawals'     => array(
				'edition' => Edition::PRO,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
amount bigint(20) NOT NULL DEFAULT 0,
currency char(3) NOT NULL,
method varchar(20) NOT NULL DEFAULT '',
details text NULL,
status varchar(20) NOT NULL DEFAULT 'requested',
note text NULL,
reference varchar(191) NOT NULL DEFAULT '',
created_at datetime NOT NULL,
processed_at datetime NULL DEFAULT NULL,
processed_by bigint(20) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
KEY user_status (user_id,status),
KEY status_created (status,created_at)",
			),
			// Pro (ADR 0007): an AI request made in the background (an outline, a lesson draft, quiz
			// questions, feedback). Its output is a draft the person reviews before anything is saved.
			'ai_jobs'         => array(
				'edition' => Edition::PRO,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
course_id bigint(20) unsigned NOT NULL DEFAULT 0,
item_id bigint(20) unsigned NOT NULL DEFAULT 0,
kind varchar(20) NOT NULL,
status varchar(20) NOT NULL DEFAULT 'queued',
input text NULL,
output longtext NULL,
error text NULL,
input_tokens int(10) unsigned NOT NULL DEFAULT 0,
output_tokens int(10) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
finished_at datetime NULL DEFAULT NULL,
PRIMARY KEY  (id),
KEY user_created (user_id,created_at),
KEY status (status)",
			),
			// Pro (ADR 0008): messages to other services (webhooks, Zapier, email marketing), sent in
			// the background and retried with backoff.
			'outbox'          => array(
				'edition' => Edition::PRO,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
channel varchar(60) NOT NULL,
event varchar(60) NOT NULL,
payload longtext NULL,
status varchar(20) NOT NULL DEFAULT 'queued',
attempts smallint(5) unsigned NOT NULL DEFAULT 0,
response_code smallint(5) unsigned NOT NULL DEFAULT 0,
response text NULL,
next_at datetime NOT NULL,
created_at datetime NOT NULL,
sent_at datetime NULL DEFAULT NULL,
PRIMARY KEY  (id),
KEY status_next (status,next_at),
KEY channel_created (channel,created_at)",
			),
			// Pro (ADR 0009): who did what, for security reviews. Kept for the retention setting.
			'audit_log'       => array(
				'edition' => Edition::PRO,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
action varchar(60) NOT NULL,
object_type varchar(30) NOT NULL DEFAULT '',
object_id bigint(20) unsigned NOT NULL DEFAULT 0,
ip varchar(45) NOT NULL DEFAULT '',
details text NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY created_at (created_at),
KEY user_created (user_id,created_at),
KEY action_created (action,created_at)",
			),
			// Money that moved: one row per charge or refund. The unique gateway reference makes a
			// webhook that arrives twice harmless.
			'transactions'    => array(
				'edition' => Edition::LITE,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
order_id bigint(20) unsigned NOT NULL,
gateway varchar(30) NOT NULL,
type varchar(10) NOT NULL DEFAULT 'charge',
ref varchar(191) NOT NULL,
amount bigint(20) NOT NULL DEFAULT 0,
currency char(3) NOT NULL,
data text NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY gateway_ref (gateway,ref),
KEY order_id (order_id)",
			),
			// Discount codes. amount is basis points for a percentage and minor units for a
			// fixed amount; course_ids limits the code to some courses (empty: any).
			'coupons'         => array(
				'edition' => Edition::LITE,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
code varchar(50) NOT NULL,
type varchar(10) NOT NULL DEFAULT 'percent',
amount bigint(20) NOT NULL DEFAULT 0,
course_ids text NULL,
min_subtotal bigint(20) NOT NULL DEFAULT 0,
usage_limit int(10) unsigned NOT NULL DEFAULT 0,
per_user_limit int(10) unsigned NOT NULL DEFAULT 0,
used int(10) unsigned NOT NULL DEFAULT 0,
starts_at datetime NULL DEFAULT NULL,
expires_at datetime NULL DEFAULT NULL,
status varchar(10) NOT NULL DEFAULT 'active',
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY code (code),
KEY status (status)",
			),
			// Each paid order that used a code, for usage and per-customer limits.
			'coupon_uses'     => array(
				'edition' => Edition::LITE,
				'columns' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
coupon_id bigint(20) unsigned NOT NULL,
order_id bigint(20) unsigned NOT NULL,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY coupon_order (coupon_id,order_id),
KEY coupon_user (coupon_id,user_id)',
			),
			// The plugin's log, shown on the Status screen.
			'logs'            => array(
				'edition' => Edition::LITE,
				'columns' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
level varchar(10) NOT NULL DEFAULT 'info',
message text NOT NULL,
context text NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY created_at (created_at)",
			),
		);
	}

	/**
	 * Short names of the tables an edition uses.
	 *
	 * @param string $edition Edition slug.
	 * @return list<string>
	 */
	public function tables_for( string $edition ): array {
		$names = array();
		foreach ( $this->definitions() as $name => $definition ) {
			if ( Edition::LITE === $definition['edition'] || Edition::PRO === $edition ) {
				$names[] = $name;
			}
		}
		return $names;
	}

	/**
	 * Create or update the tables for an edition. Never drops tables or columns.
	 *
	 * @param string $edition Edition slug.
	 * @return list<string> Short names of tables that exist afterwards.
	 */
	public function install( string $edition ): array {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset     = $wpdb->get_charset_collate();
		$definitions = $this->definitions();
		$statements  = array();
		foreach ( $this->tables_for( $edition ) as $name ) {
			$statements[] = 'CREATE TABLE ' . self::table( $name ) . " (\n" . $definitions[ $name ]['columns'] . "\n) {$charset};";
		}
		dbDelta( $statements );

		return array_values( array_filter( $this->tables_for( $edition ), array( $this, 'exists' ) ) );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $name Short name.
	 */
	public function exists( string $name ): bool {
		global $wpdb;
		// Query the table rather than SHOW TABLES, which does not list temporary tables (the
		// WordPress test library creates sites' tables that way). A missing table is an error,
		// so errors are suppressed for this one query.
		$errors = $wpdb->suppress_errors( true );
		$result = $wpdb->query( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 0', self::table( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema check.
		$wpdb->suppress_errors( $errors );
		return false !== $result;
	}

	/**
	 * Drop every plugin table. Only called by the uninstaller.
	 */
	public function drop_all(): void {
		global $wpdb;
		foreach ( array_keys( $this->definitions() ) as $name ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uninstall only.
		}
	}
}
