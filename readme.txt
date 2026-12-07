=== WPInterface LMS – eLearning, Course Builder, Quizzes & Certificates ===
Contributors: wpinterface
Tags: lms, elearning, courses, quiz, certificates
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A complete learning management system: course builder, block-editor lessons, quizzes, assignments, enrollment, progress and certificates.

== Description ==

WPInterface LMS turns a WordPress site into a school. Build courses with sections, lessons, quizzes and assignments in a modern drag-and-drop builder, write lessons in the block editor, and let students enroll, learn in a distraction-free learning area, track their progress and earn certificates.

**Everything a site needs to teach is free:**

* Unlimited courses, sections, lessons, quizzes and assignments
* A drag-and-drop course builder
* Lessons written in the block editor, with video from YouTube, Vimeo or your media library
* Ten question types, question banks, attempts, time limits and pass marks
* Free enrollment, manual enrollment and progress tracking
* Sell courses with a built-in cart and checkout: Stripe, PayPal and offline payments, coupons, tax, refunds and order emails
* A focused learning area with a curriculum sidebar
* Student dashboard, instructor dashboard and instructor registration
* Course reviews, questions and answers
* Certificates you design, saved as PDF, with a public verification page
* Content drip, prerequisites, access length and enrollment windows
* Lesson notes, bookmarks, notifications, course announcements and live lessons
* Video, audio and PDF lessons with transcripts, and protected lesson files
* Reminders, a daily "new lessons are open" email, and emails of your own for any event
* A schedule for each student, with a private calendar feed
* Teaching assistant and read-only viewer roles
* Editable emails and a sales and enrollment overview
* Move from Tutor LMS, LearnDash, LifterLMS, LearnPress or Masteriyo with students and progress, after a preview of what comes over
* Widgets for Elementor, Bricks and Divi
* Works with page caches such as WP Rocket, LiteSpeed Cache and Cloudflare APO
* Or sell through WooCommerce or Easy Digital Downloads
* Works with block themes and classic themes
* REST API, WP-CLI and Abilities API for developers

**WPInterface LMS Pro** (sold separately) is for schools and businesses: subscriptions and memberships, course bundles, more payment gateways, groups and cohorts with team seats and start dates, checkout questions, multiple instructors and revenue sharing, a gradebook, Zoom and Google Meet, AI course drafts and an AI tutor, analytics, single sign-on, white label, and integrations with marketing tools. Nothing in the free edition depends on it.

== Installation ==

1. Install and activate the plugin.
2. Go to LMS → Courses and create your first course.
3. Press **Run the setup** in the welcome notice (or LMS → Tools → Run the setup again). The setup creates the My Learning, Instructor, Verify Certificate and Checkout pages.
4. To sell a course, set its enrollment to Paid in the course builder, then turn on a payment method on LMS → Payments.

== Frequently Asked Questions ==

= Does the free version limit the number of courses or students? =

No. Nothing in the free edition is limited by count, time or license.

= Does it work with my theme? =

Yes. Course pages are block templates on block themes, and the plugin ships PHP templates for classic themes, which you can override from your theme's `wpinterface-lms/` folder.

= Does the plugin send data anywhere? =

Only to the payment services you turn on, and to the video service of a video you embed. Until you enter Stripe or PayPal keys on LMS → Payments, the plugin makes no requests to a payment service. See External services below.

= My site runs on nginx. Are students' files private? =

Students' assignment files are stored in `wp-content/uploads/wpinterface-lms/private/`, with random file names, and are downloaded through signed links that expire. Apache and LiteSpeed also obey the folder's `.htaccess` file. nginx ignores it, so add this rule to your site's server block and reload nginx:

`location ^~ /wp-content/uploads/wpinterface-lms/private/ { deny all; }`

LMS → Status shows a warning with the exact line for your site when it runs on nginx.

= What does it not do? =

* Certificates are saved as PDF from the browser's print dialog; the plugin does not create PDF files on the server.
* Downloads in paid lessons are given through links made for each student, which expire. The files stay in your Media Library, so a file's own address still works for anyone who finds it.
* There is no SCORM, xAPI or H5P import yet.
* Live lessons link to the meeting service you use; video calls are not hosted by the plugin.
* Emails are sent with WordPress's own mailer. For reliable delivery, use an SMTP or email-service plugin.

= Can I move from another LMS plugin? =

Yes. LMS → Tools finds courses from Tutor LMS, LearnDash, LifterLMS, LearnPress and Masteriyo on the same site and brings over courses, lessons, quizzes, students, their progress and reviews in the background. The other plugin's data is only read, never changed, and running it again brings only what is new. From the command line: `wp publms migrate run tutor`.

= Does it work with page caching? =

Yes. Course and catalogue pages stay cacheable; the learning area, checkout and dashboards are kept out of page caches automatically, for WP Rocket, W3 Total Cache, LiteSpeed Cache and Cloudflare APO.

= Do buyers' card details touch my site? =

No. Card and PayPal payments happen on Stripe's or PayPal's own page; the site only learns whether the payment went through.

== External services ==

The plugin connects to the payment services only when a site administrator turns them on and enters their keys on LMS → Payments; nothing is sent to them before that. A video service is asked only for videos an instructor embeds from it.

**Stripe** (https://stripe.com), to take card and wallet payments for courses. When a buyer places an order and chooses Stripe, the plugin sends Stripe the order number, the course names and prices, the currency, the buyer's email address, the site's name (in the payment's description), the site's address and the order's key (in the payment's metadata) and the addresses to return to, and receives a payment page address. When the buyer returns, and when Stripe calls the site's webhook, the plugin asks Stripe whether that payment went through. Refunds made on LMS → Orders send Stripe the payment's reference, the amount and the reason you give. Stripe's terms: https://stripe.com/legal/ssa and privacy policy: https://stripe.com/privacy

**PayPal** (https://www.paypal.com), to take PayPal and card payments for courses. When a buyer places an order and chooses PayPal, the plugin sends PayPal the order number, the course names, the total, the currency, the site's name and the addresses to return to. When the buyer returns, the plugin asks PayPal to capture the payment. When PayPal calls the site's webhook, the plugin asks PayPal to confirm the message is genuine. Refunds made on LMS → Orders send PayPal the capture's reference, the amount and the reason you give (shown to the buyer as a note). PayPal's terms: https://www.paypal.com/legalhub/useragreement-full and privacy statement: https://www.paypal.com/myaccount/privacy/privacyPrep

**Video services** (such as YouTube or Vimeo), to show a lesson's or course's video. When an instructor gives a lesson or course a video address from such a service, WordPress's own oEmbed asks that service for its player, sending the video's address; the answer is kept for a day. The player then loads from the service in the visitor's browser, under that service's own terms and privacy policy, for example YouTube's (https://www.youtube.com/t/terms, https://policies.google.com/privacy) and Vimeo's (https://vimeo.com/terms, https://vimeo.com/privacy). Nothing is sent to a video service for videos from the Media Library.

== Screenshots ==

1. The course builder: sections, lessons, quizzes and assignments, dragged into order.
2. A course page in a block theme, with what students will learn and the enroll card.
3. The learning area: the course outline as a route, the lesson, and mark complete.
4. A quiz in the learning area.
5. My Learning, the student dashboard.
6. The certificate designer.

== Changelog ==

= 1.0.2 =
* Unpublished courses stay hidden: their outline, lessons and progress are not shown to students or through the REST API and sitemap.
* Instructors can no longer add lessons to other instructors' courses through the REST API, or read their private courses.
* Assignment answers are plain text.
* Stricter sanitizing of checkout fields, uploads and REST input; escaped block output.
* Video embeds are cached for a day.

= 1.0.1 =
* Guest checkout creates the buyer's account without signing it in: the buyer sets a password from WordPress's email, then logs in.
* The command-line course export prints the course to the screen instead of writing a file.

= 1.0.0 =
* First public release, as WPInterface LMS.
* Reminders for students who stopped, and a daily email when scheduled lessons open (off on sites that had the plugin before).
* Your own emails for any event: enrollment, completion, certificates, grades, payments and more.
* Audio and PDF lessons, with transcripts.
* Quizzes: images and sounds on questions, answers kept on the server while a student works, a warning about unanswered questions, and points by kind of question.
* A schedule on My Learning with a private calendar feed.
* Teaching assistant and LMS Viewer roles.
* A preview before migrating from another LMS, a student timeline for staff, commands in WordPress's command palette, and browser events for analytics tools.
* Protected lesson files: upload files to a lesson that never enter the Media Library; students who can open the lesson download them through links made for them, which expire.
* Paid courses' lesson downloads go through links made for each student that stop working when they lose access.
* Optionally keep the certificates of deleted accounts, so their codes still verify.
* Faster lists, reports and course pages on large sites.
* Security: data printed into inline scripts is encoded so it cannot close the script tag; REST API routes for grading, quizzes, assignments, lesson progress, enrollment, reviews and questions check permission before the request runs; the certificate's print page size and the course FAQ's structured data are added through WordPress's script and style functions.
* Security: locked lessons' video and meeting links no longer reach visitors through the WordPress REST API; course pages work again after another LMS plugin that used /courses/ is removed; nginx sites are told how to keep students' files private.

= 0.9.0 =
* Ready for the plugin directory: settings of Pro features are no longer shown in the free edition, new icon, banners and screenshots. Certificate designs place the date and the instructor side by side again. Plugin pages have space under their title in block themes. Deleting all data on uninstall also removes marketing consent, payout details and scheduled background tasks. Not yet released.

= 0.8.0 =
* Settings that hold keys and secrets are stored encrypted and never shown again. Developer hooks for settings shared across a network, the admin menu icon and capability changes. Business details at checkout are now saved. Not yet released.

= 0.7.0 =
* Developer hooks for products beyond courses, checkout details, order documents, currencies, lesson completion and certificates. Certificates can show an expiry date. Reports count sales in the store currency only. The instructor dashboard lists every course its user manages. Not yet released.

= 0.6.0 =
* Phase 5: the free edition is complete. Content drip, prerequisites, access length and enrollment windows; lesson notes, bookmarks, notifications, announcements, live lessons, course FAQ, coming soon and lesson downloads; a certificate designer with PDF; editable emails; a sales and enrollment overview; migration from Tutor LMS, LearnDash, LifterLMS, LearnPress and Masteriyo; Elementor, Bricks and Divi widgets; page-cache compatibility; accessibility and right-to-left fixes. Not yet released.

= 0.5.0 =
* Phase 4: sell courses without another plugin. A cart and one-page checkout, Stripe (hosted Checkout), PayPal and offline payments, coupons, tax by country, refunds, order emails, an Orders section in the student dashboard, and Orders, Coupons and Payments screens. Courses sold through WooCommerce or Easy Digital Downloads enroll the buyer when the order is paid and end access on a refund. Not yet released.

= 0.4.0 =
* Phase 3: staff screens for students, enrollments, grading, questions, reviews and instructors; instructor applications; public profiles; tools; a setup wizard. Every question type, question banks, the content bank and course import and export are now free. Not yet released.

= 0.3.0 =
* Phase 2: enrollment, progress, the learning area, quizzes, assignments, certificates, reviews, Q&A, emails, and a full-width course catalogue, course page and student dashboard. Not yet released.

= 0.2.0 =
* Phase 1: the course builder, the content model, quiz questions and grading, and the courses screen. Not yet released.
