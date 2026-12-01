# ESPC Evaluation System

The ESPC Evaluation System is a role-based web application for managing employee performance reviews, client evaluations, attendance assessments, evaluation assignments, and HR activity logs. It uses PHP and MySQL/MariaDB with a responsive, AJAX-driven interface.

## Overview

The application combines employee, supervisor, HR, admin, and client workflows into one system:

- Employees and agents are organized by role, position, project, supervisor, hire date, and employee ID.
- Supervisors complete evaluation cycles for their assigned agents.
- HR and administrators review submitted evaluations and attendance data.
- Clients can complete secure, token-based evaluations without a normal account login.
- HR-related activity and evaluation feeds are available through real-time notifications.
- Evaluations can be exported or emailed as PDF scorecards.

## Core Features

### Authentication and Account Security

- Email and password login with PHP password hashing verification.
- Session-based authentication with a 4-hour inactivity timeout.
- Forgot-password workflow using secure reset tokens that expire after one hour.
- Password updates for authenticated users.
- Role-aware navigation and page permissions.
- Login, profile, evaluation, and administrative actions recorded in system activity logs.

### Dashboard and Evaluation Management

- Role-aware dashboard for employees, supervisors, HR, and administrators.
- Completed and pending/in-progress evaluation filters.
- Automated evaluation milestones based on the employee's date of hire:
  - 3rd Month Probationary
  - 5th Month Regularization
  - Annual Review
  - Mid-Year Review
- Manual milestone selection where a review cycle is explicitly assigned.
- Weighted employee and client evaluation scoring.
- Attendance score integration within evaluation calculations.
- Historical evaluation lookup by employee and year.
- Evaluation deletion for authorized users.
- Detailed scorecard modals and performance summaries.

### Employee Administration

- Create employee and administrator accounts.
- Edit employee identity, position, date of hire, project, and supervisor.
- Employee search and pagination.
- Employee status management.
- Assign or remove team-leader roles.
- View assigned clients and custom tasks.
- Restore or remove employee records.

### Client Administration

- Add, edit, search, and remove client records.
- Display assigned employees beneath each client.
- Link agents to clients and configure assignment details.
- Track assigned hours, start dates, and weight percentages.
- Generate secure client evaluation links.
- Dispatch evaluation links by email.
- Restrict client evaluation links after submission or expiration.

### Evaluation Metrics and Custom Tasks

- Create, edit, search, and delete evaluation questions or criteria.
- Separate questions by role and custom descriptions.
- Map evaluation metrics to agents or client assignments.
- Create agent-specific custom tasks.
- Link or unlink custom tasks from an employee evaluation.
- Group and calculate metric results by category.

### Attendance Logs

- Upload multiple monthly attendance CSV files at once.
- Automatic month detection from uploaded filenames.
- Attendance calendar and monthly status view.
- Track attendance status and infractions.
- Delete uploaded attendance registry records.
- Recalculate attendance values used by evaluations.

### Notifications and Reporting

- Live supervisor and HR evaluation notification feed.
- Read/unread notification indicators.
- Notification polling without a full page refresh.
- PDF scorecard generation using Dompdf.
- Scorecard PDF download.
- Scorecard email delivery using PHPMailer.
- Client evaluation acknowledgment page.
- System activity log filtering and inspection.

### Public Client Evaluation Portal

- Secure client evaluation route that does not require an internal account login.
- Agent and client context loaded from the evaluation token.
- Client ratings and comments submitted through a dedicated form.
- Duplicate submission prevention.
- Evaluation period and mapping validation.

## User Roles and Navigation

| Role | Typical access |
| --- | --- |
| Admin | Full administrative navigation, employee/client management, assignments, metrics, reports, logs, and settings |
| Supervisor | Employee evaluation entry, employee management, metrics, client assignments, custom tasks, notifications, and evaluation reporting |
| HR | Attendance logs, evaluation summaries, notifications, evaluations, and HR review workflows |
| Agent/Employee | Dashboard and evaluation views permitted by account permissions |
| Client | Public token-based evaluation form only; no access to the internal dashboard |

Navigation is role-protected in the PHP controller and is also organized by available role permissions in the sidebar.

## Interface and UI Style

The interface uses a custom SPA-style dashboard layout:

- Dark slate sidebar with orange highlight states.
- Warm orange and pale yellow accent colors.
- Light gray application canvas and white content cards.
- Rounded panels, pills, badges, and modal dialogs.
- Lucide outline icons.
- Tailwind-style utility classes loaded through Tailwind CDN.
- Alpine.js for menus, dropdowns, mobile navigation, and modal state.
- jQuery and AJAX for component loading, searches, forms, uploads, notifications, and pagination.
- Responsive desktop and mobile sidebar behavior.
- Fade, scale, loading, toast, success, and error animations.
- Color-coded statuses for completed, pending, attendance, success, warning, and error states.
- Main dashboard components are loaded through `index.php` and `assets/js/dashboard-engine.js` without a separate framework build step.

The application is usable on modern Chrome, Edge, and Firefox browsers. An internet connection is required for CDN-hosted Tailwind CSS, Alpine.js, Lucide, Google Fonts, and jQuery unless those assets are vendored locally.

## Technology Stack

- PHP 8.2 or compatible
- MySQL or MariaDB with `mysqli`
- Apache
- Tailwind CSS CDN
- Alpine.js CDN
- jQuery 3.7.1
- Lucide Icons
- Dompdf
- PHPMailer
- AJAX and Fetch-style JSON/PHP endpoints
- CSV file processing

Bundled dependencies include:

- `dompdf/` for PDF rendering
- `phpmailer/` for SMTP email delivery

The PHP application does not currently require Composer or Node.js for normal runtime setup.

## Project Structure

```text
eval/
|-- api/                  JSON, email, PDF, client portal, and mutation endpoints
|-- assets/
|   |-- images/           Logos and favicon
|   `-- js/
|       `-- dashboard-engine.js
|-- classes/
|   |-- SystemController.php
|   `-- SystemLogger.php
|-- components/           Role-based dashboard feature components
|-- config/
|   `-- db.php            MySQL/MariaDB connection settings
|-- dompdf/               Bundled PDF library
|-- phpmailer/            Bundled SMTP library
|-- partialsss/           Partial PHP form rows
|-- images/               Additional application images
|-- index.php             Authenticated dashboard shell and AJAX router
|-- login.php             Login and password recovery screen
`-- logout.php            Session logout
```

## Detailed Installation Guide

### 1. Install XAMPP

Use XAMPP on Windows for the simplest setup.

1. Install XAMPP to `C:\xampp` or your preferred location.
2. Enable the following Apache/PHP extensions if they are not active:
   - `mysqli`
   - `mbstring`
   - `openssl`
   - `gd`
   - `dom`
   - `xml`
   - `zip`
3. Start **Apache** and **MySQL** in the XAMPP control panel.
4. Confirm PHP is available:

```powershell
cd C:\xampp\php
.\php.exe -v
```

PHP 8.2.12 is the runtime version currently used and verified for this workspace. PHP 8.1 or newer is recommended.

### 2. Place the Application

Copy or clone this repository into:

```text
C:\xampp\htdocs\eval
```

The application root URL will normally be:

```text
http://localhost/eval/
```

Do not rename `C:\xampp\htdocs\eval` or move the application after generating client links unless the public base URL is retested.

### 3. Create the Database

Open phpMyAdmin:

```text
http://localhost/phpmyadmin
```

Create a database named:

```text
aov_evaluation
```

Use `utf8mb4` as the database and table character set.

The repository includes [aov_evaluation_startup_dump.sql](aov_evaluation_startup_dump.sql), a complete database snapshot containing both schema and existing records. It creates/uses the `aov_evaluation` database and includes database routines, triggers, and events. Follow the import steps below to install it.

Do not create the database name as `test` or another name without updating `config/db.php`.

#### Import the dump with phpMyAdmin

1. In phpMyAdmin, create and select the `aov_evaluation` database. Use `utf8mb4` if prompted.
2. Open the **Import** tab.
3. Choose `aov_evaluation_startup_dump.sql` from the project directory.
4. Keep the format set to **SQL**, then click **Import** or **Go**.
5. Confirm the import completes and the expected tables appear in the database.

The dump includes a `CREATE DATABASE` and `USE` statement, so it can also create/select the database when imported with a MySQL account that has permission to create databases. Creating and selecting the database first in phpMyAdmin is the clearer option.

#### Import the dump with the MySQL command-line client (Windows)

Open **Command Prompt** and run the following from the project directory (adjust the XAMPP path if yours differs):

```bat
cd /d C:\aovxampp\htdocs\eval
C:\aovxampp\mysql\bin\mysql.exe --host=localhost --user=root < aov_evaluation_startup_dump.sql
```

For a MySQL account with a password, add `--password` to the `mysql.exe` command and enter it when prompted. Avoid putting the password directly in the command.

This is a full snapshot, not an empty schema or anonymized sample database. Import it into a new or empty `aov_evaluation` database. Back up any existing database before importing; importing over existing tables or records can fail because of duplicate data.

### 4. Configure the Database

Edit [config/db.php](config/db.php):

```php
$host   = 'localhost';
$user   = 'root';
$pass   = '';
$dbname = 'aov_evaluation';
```

For XAMPP with a default installation, the common values are:

- Host: `localhost`
- User: `root`
- Password: empty
- Database: `aov_evaluation`

For a hosted or remote database, replace the host, username, password, and database name. Never commit real production credentials.

Restart Apache after making configuration changes.

### 5. Configure Email and Public URLs

The application uses PHPMailer for password recovery, evaluation emails, and scorecard delivery. SMTP settings are currently configured in [classes/SystemController.php](classes/SystemController.php), while other mail endpoints may contain their own configuration.

Before production use:

1. Replace the SMTP host, username, password, sender name, and port with an authorized mail account.
2. Use an app password or secret store approved by the mail provider.
3. Remove or rotate any credentials that should not remain in source code.
4. Use HTTPS for public client evaluation and password reset links.
5. Confirm that `getBaseUrl()` correctly detects the public folder name and protocol.

The client evaluation, reset, and PDF routes rely on the host name and application path detected from the HTTP request.

### 6. Verify Required Folders

Confirm these files and directories exist at the application root:

- `index.php`
- `login.php`
- `logout.php`
- `config/db.php`
- `classes/SystemController.php`
- `components/`
- `assets/js/dashboard-engine.js`
- `phpmailer/`
- `dompdf/vendor/autoload.php`

Ensure the web-server account can read the application files and can write anywhere required by PDF/email or temporary upload operations. In XAMPP, CSV uploads use PHP temporary storage and do not need a permanent application upload directory.

### 7. Open the Application

Start Apache and MySQL, then open:

```text
http://localhost/eval/login.php
```

Use an existing account from the restored database.

If no account exists, an administrator or database administrator must create the first account using the application or database tooling. Newly created client records or certain employee workflows may have an initial password in the application code; change it immediately after first login.

To sign out, use **Logout** in the sidebar.

## Production and Deployment Checklist

- Use HTTPS.
- Replace local database credentials and remove default passwords.
- Rotate and externalize SMTP credentials.
- Restrict database and PHP file permissions.
- Do not expose phpMyAdmin publicly.
- Disable `display_errors` and keep PHP logs outside the web root.
- Use a real database backup/restore procedure.
- Restrict public access to reset and client evaluation token routes.
- Configure Apache to use secure session cookies.
- Back up MySQL/MariaDB and the application directory regularly.
- Serve CDN assets locally if internet access may be unavailable.
- Test evaluation cycles, notification polling, email delivery, PDF export, and attendance CSV imports in the target environment.

## Running the Application

For local development:

1. Start Apache and MySQL.
2. Open `http://localhost/eval/login.php`.
3. Sign in with an authorized database account.
4. Navigate through the sidebar.
5. Add or restore data as appropriate for your environment.

The main SPA endpoints are handled in [index.php](index.php), while component logic is split into [components/](components/) and [assets/js/dashboard-engine.js](assets/js/dashboard-engine.js).

## Maintenance Notes

- Password reset links expire after one hour.
- Sessions expire after 4 hours of inactivity.
- Evaluation milestone calculations use the current year and employee hire date unless a manual cycle is supplied.
- Tailwind, Alpine.js, Lucide, Google Fonts, and jQuery are loaded from CDNs, so offline or restricted networks may require local copies.
- Database names and credentials are defined in [config/db.php](config/db.php).
- The Dompdf and PHPMailer libraries are bundled; reinstalling or replacing vendor folders may break PDF/email features.

## License

The project is an internal ESPC evaluation application. Confirm and add the appropriate organization license and third-party dependency terms before external distribution.
