# 📌 Pro Bookmark Manager

PHP 7.4+ · MySQL / MariaDB · SortableJS

A bookmark manager with separate user libraries, one administrator, light and dark themes, and XML backups. Accounts, categories and bookmarks are stored in MySQL.

- - -

## ✨ Core features

**MySQL storage**  
Users, categories and bookmarks live in three tables (see `database.sql`).

**Live URL preview**  
Colour‑coded lines (new/duplicate/comment) with click to select.

**Multi‑category**  
Create categories on the fly, reorder with drag & drop.

**Auto‑fetch titles**  
The administrator can fetch titles using cURL in their own library. Members can add titles manually with Edit.

**Comments & notes**  
Attach comments to URLs or create standalone notes.

**Instant search**  
Filter bookmarks across all categories.

- - -

## Pages

| Page | File | What it does |
|---|---|---|
| Home | `public/index.php` | Introduction and shortcuts |
| Sign in / Register / Reset | `public/bookmarks.php?account=…` | Accounts |
| Library | `public/bookmarks.php` | Add, edit, delete and sort bookmarks |
| Search | `public/search.php` | SQL search with a category filter |
| Statistics | `public/stats.php` | Counts and bar charts |
| XML backup | `public/backup.php` | Export, import and preview XML |
| Profile | `public/profile.php` | Change password |
| Help | `public/help.php` | Questions loaded from `help.xml` |
| Admin | `public/admin.php` | Manage members (administrator only) |

Built with HTML, CSS, JavaScript, XML, PHP and SQL (MySQL).

- - -

## Setup with XAMPP (Windows)

1. Copy this folder to `C:\xampp\htdocs\bookmark`.
2. Open the XAMPP Control Panel and start **Apache** and **MySQL**.
3. Open <http://localhost/bookmark/public/>, select **Sign in**. The first run creates the `bookmark_manager` database and its tables automatically, then asks you to create the administrator account.

Database defaults are in `config.php` (they match a fresh XAMPP: host `127.0.0.1`, port `3306`, user `root`, empty password). To change them on your machine, copy `config.local.example.php` to `config.local.php` and edit it; that file is ignored by Git. If you prefer to build the database yourself, create `bookmark_manager` in phpMyAdmin and import `database.sql`.

Required PHP extensions (all enabled in XAMPP): PDO MySQL, sessions, SimpleXML, XMLWriter, cURL, mbstring.

Without XAMPP you can still use PHP's built-in server with MySQL running: `php -S 127.0.0.1:8000 -t public`, then open <http://127.0.0.1:8000/bookmarks.php>.

Always open the app through the `public/` folder. The root-level PHP files refuse direct requests, and the included `.htaccess` blocks them under Apache. Anyone who can reach the sign-in page can register once the administrator exists.

### Moving from the old file-based version

If you used the earlier SQLite + JSON version, keep its `private/` and `bookmarks/` folders in the project root and run `php migrate_json.php` once. It copies users and every library into MySQL and can be run again safely.

## Accounts and recovery

- Existing owners sign in with their original credentials. The first run imports the hash from `owner.json` into MySQL. A new installation prompts the first local visitor to create the sole administrator.
- Select **Create account** to register a member. Use at least 12 password characters (72 bytes maximum). Each account has a separate library. The administrator can manage all libraries.
- Save the recovery code shown after registration, first sign-in after upgrade, or a successful reset. **Forgot password?** accepts your username, recovery code and a new password. Resetting revokes previous sessions and codes. No email service is required.
- The administrator can issue a 30-minute code after verifying a member’s identity. If the administrator loses their code, run `php recover-admin.php` in a private terminal on the host.
- **Admin** shows sign-ins, last activity, storage and library counts. Activity updates at most once per minute. **Manage library** switches the active library across all tabs in the current session. **Disable** revokes access while retaining the library.

### Member monitoring

Open **Admin** to see the registered member count, registrations today, disabled accounts and a seven-day signup chart. These figures exclude the administrator. Recently active counts enabled members with a recorded request in the past five minutes. The dashboard uses India Standard Time. The summary refreshes every 30 seconds while visible. Use **Refresh account list and usage** for updated individual records and storage totals.

## Data

Everything is in the MySQL database `bookmark_manager`: `users`, `categories` (ordered per user) and `bookmarks` (ordered per category). Back up with phpMyAdmin's Export or `mysqldump bookmark_manager`. Deleting a category removes its bookmarks automatically. Never drop the `users` table to reset a password; use the recovery flow above.

The theme follows the device preference until you choose **Light mode** or **Dark mode**. The browser remembers your selection.

## XML backups

**Export XML** downloads all categories, links, titles and notes. Treat this file as private. **Import XML** accepts this app’s exports and XBEL bookmark files up to 10 MB, subject to PHP upload limits. XBEL folders become categories (nested folders use `Parent / Child` names); bookmarks stored directly in the XBEL root go into **Imported Bookmarks**. Imports merge by category name and skip matching URLs and identical notes within a category. Back up before importing. A write failure can leave a partial import.

## 📥 Adding bookmarks – smart preview

Paste any mix of URLs and text into the big textarea. The preview below colour‑codes each line:

*   🟢 new URL – will be added
*   🔴 duplicate URL – already exists (shows category)
*   🟡 comment – attached to previous URL
*   ⚪ standalone note – text without URL

Click on any line to select it, then hit **Remove selected** to delete lines before submitting. No page reload – just instant adjustment.

### Example paste

```
https://example.com
This is a comment for the above URL
https://github.com/trending
https://stackoverflow.com/questions
A standalone note (no URL attached)
```

→ The first URL gets the comment, second and third URLs get no comment, last becomes a note.

## ✏️ Editing & deletion

*   Click **Edit** on any bookmark to change URL, title or comment. Leave all fields empty to delete that entry.
*   Use the trash icon next to a bookmark to delete it immediately.
*   To delete a whole category, click the button on its header.
*   Categories can be reordered by dragging the header; order is saved in the database.

## 🔍 Search

The search box filters **visible bookmarks only** (client‑side). It scans all text (title, URL, comment) and hides non‑matching entries. Empty categories collapse automatically.

## 📌 Duplicate handling

*   When adding new bookmarks, the script prevents duplicate URLs inside the same category (first occurrence wins).
*   The preview highlights duplicates across _all_ categories, so you know before submitting.
*   Editing a bookmark does not re‑check duplicates (assumed you want to keep the URL).

## 🧰 Interface dependencies

*   Local styles in `public/app.css` and inline SVG icons in `theme.php`
*   SortableJS 1.15 from jsDelivr enables drag‑and‑drop category ordering.

See Local setup for PHP extension requirements.

## 🛠️ Troubleshooting

*   **"Cannot connect to MySQL"** – start MySQL in the XAMPP Control Panel and check `config.php` / `config.local.php`. If port 3306 is taken by another MySQL, move XAMPP's MySQL to 3307 and set `DB_PORT` in `config.local.php`.
*   **Bookmarks not saving?** Check the Apache/PHP error log for `save_category failed`.
*   **Titles not fetched** – cURL may be disabled or timeout. The site works fine without titles.
*   **Blank page on save** – check PHP error logs. The script uses `header("Location")` after POST, so any output before that breaks redirection.
*   **Duplicate URL not detected** – comparison is strict (full URL). “https://a.com” ≠ “http://a.com”.

## 🧪 Under the hood

*   **storage.php** – `load_category()`, `save_category()`, `load_index()`, `save_index()` and `delete_category()` read and write MySQL for the active library (`LIBRARY_ID`, set in `auth.php`).
*   **fetch_title()** – uses cURL with a short timeout, follows redirects, extracts charset and title.
*   **live preview javascript** – compares input lines against `existingUrls` (injected from PHP).
*   **selection & removal** – purely client‑side, modifies the textarea before submit.
