# Barangay Information System

## OpenCode Development Specification

> **Project type:** Web-based information system only.\
> This project must be a browser-accessible website. Do not create a
> mobile application, desktop application, installable app, or separate
> software client.

## 1. Project Overview

Build a complete **Barangay Information System (BIS)**: a web-based
platform for managing barangay records, resident information, service
requests, programs, announcements, and reports.

The system should help barangay officials manage records and services
efficiently, while allowing residents to submit requests and monitor
their status online.

### General Objective

To develop a Barangay Information System that provides an efficient,
accurate, and convenient way to manage barangay records, services, and
communication.

### Specific Objectives

1.  Develop a centralized database for storing and managing resident
    information.
2.  Allow barangay officials to process requests and issue clearances
    online.
3.  Provide a system for tracking and monitoring barangay programs and
    services.
4.  Enable constituents to submit requests and complaints
    electronically.
5.  Generate reports and statistics for better decision-making.
6.  Ensure data security and proper access control for all users.
7.  Evaluate the system in terms of functionality, usability,
    reliability, and performance.

## 2. Instructions for OpenCode

Act as a senior full-stack web developer, system architect, UI/UX
designer, and database administrator.

Inspect the existing project directory before making changes. If the
project already contains working code, preserve its architecture where
practical and extend it. If it is empty, choose a suitable web
development stack.

**Build the actual working website, not just a mockup or static
interface.** Implement the frontend, backend, database, authentication,
authorization, and the features described below. Create and modify
project files directly. Do not stop after writing a plan.

### Web-only requirement

-   The deliverable is one responsive website accessed through a web
    browser.
-   Do not build Android or iOS applications.
-   Do not build a desktop application.
-   Do not create a separate mobile app or desktop client.
-   Mobile responsiveness means the website should adapt to phone
    screens; it does not mean creating a mobile application.
-   Do not add PWA installation features or app packaging unless
    explicitly requested later.

## 3. Recommended Technology Stack

First inspect the existing project and use its current framework if it
is suitable. Do not replace a working stack without a clear reason.

If starting from an empty folder, use a straightforward, maintainable
web stack compatible with a typical local PHP/MySQL environment:

-   Frontend: HTML5, CSS3, JavaScript, Bootstrap 5.
-   Backend: PHP 8.2 or later.
-   Database: MySQL.
-   Database access: PDO with prepared statements.
-   Charts: Chart.js.
-   Icons: Bootstrap Icons or Font Awesome.
-   Local development: XAMPP-compatible.

Keep frontend, backend, database configuration, reusable components, and
business logic organized in separate files.

## 4. User Roles and Permissions

Implement secure, server-enforced role-based access control.

### Administrator

-   Manage user accounts and roles.
-   Manage resident records and barangay officials.
-   Manage service types and certificate templates.
-   Review, approve, reject, and process requests.
-   Manage complaints, programs, projects, and announcements.
-   View and generate reports.
-   Manage system settings and activity logs.

### Barangay Staff / Secretary

-   View and manage resident records according to permissions.
-   Review and process resident requests.
-   Prepare certificates for authorized approval.
-   Update request statuses.
-   Manage complaints and record barangay activities.
-   View permitted reports.

### Barangay Captain / Authorized Officials

-   View dashboard statistics.
-   Monitor resident records and barangay services.
-   Review and approve requests within their authority.
-   Monitor programs and projects.
-   View reports and community concerns.

### Resident / Constituent

-   Register and log in.
-   Manage their own profile.
-   Submit certificate and service requests.
-   Submit complaints and concerns.
-   Track request status and history.
-   View announcements and programs.
-   Receive system notifications.

Do not rely on hiding interface elements alone. Every protected
operation must verify the user's role and permissions on the server.

## 5. Required Website Modules

### 5.1 Login and Authentication

Implement:

-   User registration and login.
-   Secure password hashing.
-   Logout and session management.
-   Role-based dashboard redirection.
-   Account activation and deactivation.
-   Input validation and clear error messages.
-   Secure password recovery workflow, if email delivery is configured.
-   Session timeout and login activity tracking.

### 5.2 Resident Management

Allow authorized staff to add, view, edit, search, filter, and archive
resident records.

Resident fields should include:

-   Resident ID.
-   First name, middle name, last name, and suffix.
-   Gender.
-   Date of birth and automatically calculated age.
-   Civil status and nationality.
-   Contact number and email address.
-   Complete address and purok/sitio.
-   Occupation and educational attainment.
-   Voter status.
-   Household number.
-   Registration date.
-   Optional profile photo.

Include resident profile pages with household information and request
history. Use pagination for large lists and prevent unauthorized users
from viewing private resident data.

### 5.3 Service Request Management

Allow residents to submit requests for:

-   Barangay Clearance.
-   Certificate of Indigency.
-   Certificate of Residency.
-   Business Clearance.
-   Other configurable barangay certificates or services.

Each request should record:

-   Request ID.
-   Resident.
-   Service or certificate type.
-   Purpose.
-   Submission date.
-   Required attachments, if any.
-   Current status.
-   Staff remarks and assigned staff.
-   Processing and approval dates.
-   Release details.

Use this workflow:

1.  Resident submits a request.
2.  The system saves the request and assigns a reference number.
3.  Authorized staff reviews it.
4.  Staff approves it, rejects it with a reason, or requests additional
    information.
5.  An authorized official approves the certificate when required.
6.  Staff prepares and marks the certificate ready for pickup or
    release.
7.  The resident receives a status notification.
8.  Staff records the release.

Suggested statuses: Pending, Under Review, For Compliance, Approved,
Rejected, Ready for Pickup, and Released.

Create printable certificate templates with configurable barangay
details, document number, date, purpose, and authorized signatories. Do
not fabricate signatures or bypass required approvals.

### 5.4 Barangay Records Management

Implement:

-   Uploading and storing authorized documents.
-   Document categories.
-   Document title, description, reference number, and date.
-   Search and filtering.
-   View and download permissions.
-   Editing metadata.
-   Archiving records.
-   File type and size validation.

Suggested categories include Administrative Records, Resident Records,
Resolutions, Ordinances, Financial Records, Certificates, and Other
Documents.

### 5.5 Programs and Projects Management

Allow authorized users to create, update, view, and archive barangay
programs and projects.

Fields:

-   Project title and description.
-   Category.
-   Start and end dates.
-   Budget.
-   Location.
-   Target beneficiaries.
-   Responsible official.
-   Implementation status.
-   Optional supporting images or documents.

Statuses: Planned, Ongoing, Completed, and Cancelled.

Track beneficiaries and progress. Display active and completed programs
to residents where appropriate.

### 5.6 Communication and Announcements

Implement:

-   Creation and publication of announcements.
-   Barangay news and advisories.
-   Upcoming activities and schedules.
-   Notifications for request status changes.
-   Notification history.
-   Public-facing announcements page.

Only authorized staff should be able to publish or edit official
announcements.

### 5.7 Reports and Analytics

Generate reports from actual database records.

**Resident reports** - Total registered residents. - Population by
gender. - Age distribution. - Civil status distribution. - Residents per
purok. - Voter status.

**Service reports** - Total requests. - Pending, approved, rejected, and
released requests. - Most requested certificates. - Requests by date
range.

**Program reports** - Total programs. - Ongoing and completed
projects. - Beneficiary totals. - Budget summaries.

Include date filters, print-friendly layouts, and PDF or CSV export
where supported. Charts must use actual database results, not hardcoded
sample statistics.

### 5.8 Search and Filtering

Provide search and filters for resident names, resident IDs, household
numbers, purok, request IDs, service types, statuses, project names,
document categories, and date ranges.

Use safe, efficient database queries and pagination.

### 5.9 Dashboard

Create an administrative dashboard with dynamic summary cards for:

-   Total residents.
-   Male and female residents.
-   Pending requests.
-   Approved requests.
-   Ongoing programs.
-   Completed projects.

Include charts for population, age distribution, and monthly service
requests, plus recent registrations, recent requests, upcoming
activities, announcements, and system activity.

Create a separate resident dashboard showing a welcome message, profile
summary, submitted requests, request statuses, recent announcements, and
upcoming activities.

### 5.10 Data Security

Implement:

-   Password hashing.
-   Prepared SQL statements.
-   Server-side input validation.
-   Output escaping to prevent XSS.
-   CSRF protection.
-   Secure session handling.
-   Role-based access checks.
-   File upload validation and safe storage.
-   Restricted access to sensitive resident information.
-   Activity logs for important administrative actions.
-   Safe error handling without exposing database credentials or
    internal details.

Follow privacy-by-design principles. Collect only information needed for
the system's stated functions and restrict access to personal data.

## 6. Website Interface and Design

Create a professional, clean, modern, and responsive government-service
website.

### Visual direction

-   Primary color: deep navy or blue.
-   Secondary color: white.
-   Accent: soft blue.
-   Page background: light gray or off-white.
-   Cards: white with subtle borders or shadows.
-   Use consistent spacing, readable typography, and clear icons.
-   Avoid clutter, excessive gradients, distracting animations, and
    unnecessary decoration.

### Administrative layout

Use a sidebar with:

-   Dashboard.
-   Residents.
-   Service Requests.
-   Barangay Records.
-   Programs and Projects.
-   Announcements.
-   Reports and Analytics.
-   User Management.
-   Activity Logs.
-   Settings.
-   Logout.

Use a top navigation area for the barangay identity, page title,
notifications, and user profile.

### Resident portal

Provide:

-   Dashboard.
-   My Profile.
-   Request a Certificate.
-   My Requests.
-   Complaints.
-   Announcements.
-   Notifications.
-   Logout.

### Responsive behavior

The website must work in desktop, laptop, tablet, and mobile web
browsers. Use responsive navigation, forms, cards, and tables. This is a
responsive website, not a separate mobile application.

## 7. Database Design

Create a normalized MySQL database with appropriate primary keys,
foreign keys, indexes, unique constraints, timestamps, and
relationships.

Include tables for at least:

1.  users
2.  roles
3.  residents
4.  households
5.  barangay_officials
6.  service_types
7.  service_requests
8.  request_attachments
9.  certificates
10. barangay_documents
11. document_categories
12. programs
13. beneficiaries
14. announcements
15. notifications
16. complaints
17. feedback
18. activity_logs
19. system_settings

Add any additional tables needed for a correct implementation. Avoid
unnecessary duplication and maintain referential integrity.

Provide a database schema or migration files and seed data for
development. Clearly label demonstration records as sample data.

## 8. Required Functional Behavior

Every visible control must work.

Examples:

-   Add Resident saves a record to MySQL.
-   Edit Resident updates the correct record.
-   Archive Resident changes the record's status safely.
-   Search returns matching database records.
-   Submit Request creates a real request.
-   Approve or reject updates the request and records who performed the
    action.
-   Certificate generation uses saved request and resident information.
-   Announcements are saved and displayed to the appropriate users.
-   Reports calculate real database statistics.
-   Notifications correspond to actual system events.
-   Login authenticates a real user and applies their permissions.

All forms must validate input and display useful success or error
feedback. Use confirmation prompts for destructive actions. Do not leave
nonfunctional buttons, fake links, or placeholder forms.

## 9. End-to-End Workflows

### Resident registration

1.  Resident creates an account.
2.  Resident submits the required profile information.
3.  Authorized staff verifies the information when verification is
    required.
4.  The verified record is available in the centralized resident
    database.

### Certificate request

1.  Resident logs in.
2.  Resident selects a service.
3.  Resident enters the purpose and required details.
4.  Resident submits the request.
5.  Staff reviews and processes it.
6.  An authorized official approves it when required.
7.  The system generates a printable certificate.
8.  The resident receives a status update.
9.  Staff records the release.

### Programs and projects

1.  Administrator creates a program.
2.  Authorized staff publishes its details.
3.  Residents view the published information.
4.  Staff records beneficiaries and progress.
5.  Authorized users update the project status.
6.  Reports reflect the latest saved information.

### Complaints

1.  Resident submits a complaint.
2.  Authorized staff reviews it.
3.  Staff updates its status and records appropriate remarks.
4.  The responsible personnel handles the concern.
5.  Resident receives permitted status updates.
6.  Authorized staff marks it resolved when appropriate.

## 10. Project Organization

Organize the source code into clear sections for:

-   Public pages.
-   Authentication.
-   Admin pages.
-   Staff pages.
-   Resident pages.
-   Backend handlers or controllers.
-   Database configuration and queries.
-   Reusable layouts and components.
-   CSS, JavaScript, and other assets.
-   File uploads.
-   Reports.
-   Configuration and utilities.

Do not place the entire system in one large file. Reuse components such
as the sidebar, header, footer, dashboard cards, tables, forms,
notifications, and pagination.

## 11. Testing

Test the complete website, including:

1.  Database connection.
2.  Login and logout for each role.
3.  Resident registration and profile updates.
4.  Resident CRUD and archiving.
5.  Service request submission and tracking.
6.  Approval, rejection, and release workflows.
7.  Certificate generation and printing.
8.  Document uploads and access permissions.
9.  Program and project management.
10. Announcements and notifications.
11. Complaint submission and management.
12. Reports and date filters.
13. Role-based authorization.
14. Form validation and security protections.
15. Responsive layouts in different browser sizes.

Fix errors found during testing. Check for broken links, missing pages,
invalid database queries, and controls that do not work.

## 12. Documentation and Deliverables

Create a `README.md` that explains:

-   Project overview and features.
-   Technology stack.
-   Requirements.
-   Installation and setup.
-   Database creation and import.
-   Environment configuration.
-   How to run the website locally.
-   Development login setup.
-   Main modules and user roles.
-   Troubleshooting.

Provide:

-   Complete website source code.
-   MySQL schema or SQL export.
-   Database seed/setup instructions.
-   Secure development administrator setup.
-   Installation documentation.
-   Any required local configuration example.

Do not commit real passwords, API keys, or database credentials. Provide
a setup script or seeder to create a temporary development administrator
account, and explain how to change its password.

## 13. Development Execution Instructions

Follow this sequence:

1.  Inspect the project directory and existing dependencies.
2.  Determine and document the application architecture.
3.  Set up the database schema.
4.  Implement authentication and role-based permissions.
5.  Build the shared website layout.
6.  Implement each required module.
7.  Connect every form and interface to backend operations.
8.  Implement reports, notifications, and document generation.
9.  Apply security protections.
10. Test the complete website and fix errors.
11. Write installation and usage documentation.

Make reasonable implementation decisions where details are unspecified.
Do not stop to ask about minor design choices.

Do not merely describe the code or provide snippets. Create the actual
files and implement the functionality in the current project directory.
Do not replace existing working code without a clear reason.

If an optional external service is unavailable, implement a practical
local alternative and document the limitation.

## 14. Definition of Done

The project is complete when:

-   It runs as a website in a browser.
-   It connects to its MySQL database.
-   Users can log in according to their assigned roles.
-   Resident records can be managed.
-   Residents can submit and track service requests.
-   Authorized staff can process requests.
-   Certificates can be generated and printed.
-   Barangay records can be managed.
-   Programs and projects can be managed.
-   Announcements and notifications work.
-   Complaints can be submitted and managed.
-   Reports use actual database data.
-   Permissions and security protections are enforced.
-   The layout is responsive on mobile and desktop browsers.
-   Setup instructions are documented.

**Final instruction: Build the complete, integrated, browser-based
Barangay Information System in the current project directory. Do not
create a mobile application, desktop application, or separate software
client. Implement, test, and debug the website before declaring the task
complete.**
