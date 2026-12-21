# Empre Technologies website + training & admin system

PHP 8+ site with a built-in SQLite database (no database setup needed).
Requirements: PHP 8.0+ with pdo_sqlite and mbstring (standard on cPanel), and mail() enabled for email.

## Install
1. Upload everything in this folder to `public_html`.
2. Open `https://yourdomain/admin/` — first visit asks you to create the admin account (this screen only works once).
3. Go to Admin > Settings: add your bank details (shown on invoices) and check company details.
4. Go to Admin > Courses: set the fee for each course (fees start at 0 = "Contact us") and review the seeded course content.
5. Edit `config.php`: set NOTIFY_EMAIL / FROM_EMAIL (use an address on your own domain).
6. Send a test contact message and a test enrolment, and confirm the emails arrive.

## Staff, access levels and tasks
Create staff in **Admin > Staff & access** (Super Admin only). Each person has a **job title** (CEO, CTO, CIO, Manager, Team Lead,
Operation Lead, Operation, Sales, Facilitator: labels only) and an **access level** (what they can do):

| Access level | Can do | Cannot do |
|---|---|---|
| **Super Admin** | Everything, including all deletes, staff, settings, assigning tasks | — |
| **Level 1 · Administrator** | Manage students, payments, contacts, courses (create/edit) | Delete anything; settings; staff; assign tasks |
| **Level 2 · Billing Officer** | View students (read-only); create invoices, record/confirm payments, view receipts | Edit students/contacts/courses; delete anything |
| **Level 3 · Intake Officer** | Add new students | Billing, viewing students, and all other admin |

To change what a level can do, edit `ROLE_PERMS` at the top of `lib/admin_ui.php`.
Every staff member can always see and update **their own tasks**, whatever their level.

**Tasks:** every new enrolment automatically creates a task "Review application and prepare invoice" (**Not Assigned**).
The Super Admin assigns it to a staff member (**In Progress**); unassigning returns it to **Not Assigned**. The assignee posts
updates as comments and marks it **Completed** when done. The Super Admin can also add more tasks to any student, set due dates,
re-open or reassign. Assignees get an email when a task is assigned (needs working `mail()`).

**Upgrading an existing install:** upload the new files over the old ones. The database upgrades itself on first load, and the
admin account(s) you already have become **Super Admin**. Then add your staff.

## Security (important)
* `data/` holds the database. It is blocked by `data/.htaccess` on Apache/LiteSpeed. On Nginx — or to be safest anywhere —
  move the file outside `public_html` and change `DB_PATH` in `config.php` (e.g. `/home/youruser/empre-data/empre.sqlite`).
  Admin > Settings warns you if the file is still downloadable.
* Back up the database file regularly (download `data/*.sqlite`).
* Use HTTPS. Use a strong admin password (10+ characters).

## What's in it
Public: index.php, about.php, services.php, contact.php, training.php, course.php, enroll.php, enroll-success.php (old .html addresses redirect via the root .htaccess).
Admin (/admin): Dashboard, Contacts (status + next action), Students (profile, application, plan, invoices, payments), Courses (add/edit/hide), **Services (Super Admin only: add/edit/hide/delete service areas and services)**, Staff, Tasks, Settings.
Student ID format EMP-YYYY-NNNN · Invoices INV-YYYY-NNNN · Receipts REC-YYYY-NNNN (receipt is created when a payment is Confirmed).

## Services are managed in the admin
Admin > Services controls what appears on Home, Our Services, the footer and the contact form's service list. No code or re-upload needed.
The first time the site runs it loads the portfolio from the Enhanced Company Profile; after that the Super Admin owns it.

## Editing brand copy (tagline, positioning, values, process)
Change the text in `build.py`, run `python3 build.py`, re-upload. Hero images: `assets/img/hero-1..5.svg`.
Social links: replace the "#" URLs in the SOCIAL list in `build.py`.

## Local preview
`php -S localhost:8000` in this folder, then open http://localhost:8000

## Upgrading an existing live site to this version (services in the admin)
1. Upload everything (keep your existing `data/` folder and `config.php` values; do not overwrite your database).
2. Delete the old `index.html`, `about.html`, `services.html`, `contact.html` from the live site. The new `.php` pages replace them and the root `.htaccess` forwards the old addresses.
3. Open any page once. The new services tables are created and filled automatically, then sign in as Super Admin > Services.

## SEO & Visibility (Admin → SEO & Visibility)

One console for everything search engines, social networks and AI assistants see.
- **Overview:** health score, site-wide checks with "Fix →" links, and a live **site audit** (loads every page and checks H1, word count, image alt text, canonical, structured data, speed).
- **Pages:** title, description, focus keyword, share image, canonical and noindex for every page, with a live Google and WhatsApp/LinkedIn preview. Service, course and job pages are written automatically and can be overridden. (Level 1 can edit these; everything below is Super Admin only.)
- **Business & schema:** company description, address, hours, areas served and official profiles → published as Organization / ProfessionalService structured data, with a service catalogue.
- **Technical:** live address, www / HTTPS preference, block-all switch for test copies, AI-crawler switch, default share image, extra robots.txt rules, extra notes for `llms.txt`, **IndexNow** (instant notice to Bing, Yandex and others when you change content).
- **Tracking & verification:** Google/Bing/Yandex/Facebook/Pinterest verification (paste the code or the whole meta tag), GA4, Tag Manager, Meta Pixel, Microsoft Clarity, custom head/body code. Never loaded on admin, application or portal pages.
- **Redirects & 404s:** 301/302 redirect manager and a log of broken links with one-click fixes.
- **Visibility checklist:** Google Business Profile, Bing Places, LinkedIn, directories, reviews, etc. Profiles marked Live are added to the structured data.

Generated automatically: `sitemap.xml`, `robots.txt`, `llms.txt`, per-page canonical / Open Graph / Twitter cards, JSON-LD (Organization, WebSite, Breadcrumbs, Service, Course, JobPosting), one landing page per service (`service.php?s=…`), a branded 404 page.

**After uploading:** (1) fill the Business tab (address matters most for Google Maps), (2) verify the site in Google Search Console and Bing Webmaster Tools, paste the codes in Tracking, submit `sitemap.xml`, (3) press "Notify search engines now", (4) work through the Visibility checklist.
**Upgrade notes:** replace `.htaccess` (it adds the sitemap/robots rewrites, an error page and caching); keep `data/`. If `/sitemap.xml` shows "not found", use `/sitemap.php` and `/robots.php` (your host has no URL rewriting). If the site lives in a sub-folder, change `ErrorDocument 404 /404.php` in `.htaccess`. Turn on "Force HTTPS" only after the SSL certificate works.

## Scholarship learning portal
- **Flow:** public enrol form (`enroll.php`) creates the student + a Pending enrolment and signs them in. Until admin confirms the application-fee payment (Students → the student → Payments → Confirm) only the dashboard fee prompt and profile open. Confirming starts the 4-month clock (`started_at`), unlocks everything and emails the student.
- **Settings (Super Admin):** Teaching & learning → Scholarship settings (application fee, bank details, unlock days, pass mark, cohort, open/closed); Certificates (wording, CEO name/title, signature image upload); Tutors & courses (which tutor teaches which course).
- **Roles:** create staff with the `Tutor` or `Moderator` access level. Tutors see only their courses and assigned students; moderators view everything and edit schedules only; Super Admin does everything.
- **Work:** tutors add assignments/assessments/projects/capstone (PDF, Doc, CSV…) per week; students download, upload back, tutor grades. Progress = graded weight; capstone submission = 100%; certificate issues once everything required is passed.
- **Second course:** unlocks `unlock_days` (30) after payment confirmation; Super Admin can force open/hold per student.
- **Certificates** are print / Save-as-PDF HTML with a public check at `verify.php?c=CERT-…`.
- Uploads live in `data/uploads/` (web-blocked) and are served only via permission-checked scripts. Test emails once on the live host.

## Enrolment: master setting, per-course override, bulk actions
- **Master setting** (Admin dashboard): *All training on scholarship* or *Scholarship off (normal paid enrolment)*. Only the Super Admin can change it; other staff with course or intake access **request** a change, and the Super Admin approves or declines it on the dashboard. Every change is logged.
- **Per course** (Admin → Courses → edit): *Follow the master setting* (default), *Scholarship*, or *Normal paid enrolment*. A course's own setting beats the master. Tick several courses on the Courses page to change enrolment, publish/hide, course fee, application fee or assessment cut-off in one go.
- **enroll.php**: with an invitation link it is the scholarship enrolment (always on scholarship terms). Without a link it is the normal sign-up for courses set to normal enrolment, or "enrolment is by invitation" when every course is on the scholarship.
- When a scholarship course's application dates have ended it falls back to normal enrolment (or closes), per Intake settings.

## Photo credits
Photos in `assets/img/photos/` are free-to-use images from Pexels and Unsplash (no attribution required): Taiwo Samson (Lagos aerial), Tima Miroshnichenko / Mikhail Nilov style dark security scene (Pexels 6963099), ThisIsEngineering (3861972), Kindel Media (7007181), Pexels office/training/meeting series (7689637, 3869649, 1181370), Panumas Nikhomkhai (37605911), and Unsplash server-room and team photos (photo-1573164713988, photo-1695668548342, photo-1739300293396 by Ninthgrid).
