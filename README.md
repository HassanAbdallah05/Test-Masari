# Masari — مساري

Decision-support platform for students considering Kuwait University. Laravel 13, Blade, Tailwind CSS 4, Alpine.js. Arabic (RTL) and English.

## Run it

macOS or Linux (Windows steps are in the next section):

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate:fresh --seed
npm run build
php artisan serve
```

## Set up on Windows

### 1. Install the tools

Install these once, then close and reopen PowerShell so the commands are found.

| Tool | Version | Where |
| --- | --- | --- |
| Git | any recent | https://git-scm.com/download/win |
| PHP | 8.3 or newer | Easiest: [Laravel Herd for Windows](https://herd.laravel.com/windows), which installs PHP and Composer together |
| Composer | 2 | Included with Herd, or https://getcomposer.org/download |
| Node.js | 20 LTS or newer | https://nodejs.org |

If you install PHP yourself instead of using Herd, open `php.ini` and make sure these extensions are enabled (no `;` in front of the line): `pdo_sqlite`, `sqlite3`, `mbstring`, `openssl`, `fileinfo`, `curl`, `zip`.

Check that everything is found:

```powershell
php -v; composer -V; node -v; npm -v; git --version
```

### 2. Get the code

```powershell
git clone https://github.com/HassanAbdallah05/Test-Masari.git
cd Test-Masari
```

### 3. Install and prepare

Run these one at a time, in PowerShell, inside the project folder:

```powershell
composer install
npm install
Copy-Item .env.example .env
php artisan key:generate
New-Item database\database.sqlite -ItemType File -Force
php artisan migrate:fresh --seed
npm run build
```

### 4. Run the website

```powershell
php artisan serve
```

Open http://127.0.0.1:8000 in the browser. Press `Ctrl+C` in PowerShell to stop the server.

While editing the design, run `npm run dev` in a second PowerShell window so changes show without rebuilding.

### If something goes wrong

| Problem | Fix |
| --- | --- |
| `php` or `composer` is not recognized | Reopen PowerShell after installing. If it still fails, add the PHP folder to the Windows `Path` environment variable |
| `could not find driver` | Enable `pdo_sqlite` and `sqlite3` in `php.ini`, then run the migrate command again |
| `Unable to locate file in Vite manifest` | Run `npm run build` |
| `npm` scripts are blocked in PowerShell | Run `Set-ExecutionPolicy -Scope CurrentUser RemoteSigned`, or use Command Prompt |
| Port 8000 is already in use | `php artisan serve --port=8001` |
| Page looks unchanged after editing `.env` | `php artisan config:clear` |

## Accounts

Demo accounts are created by the seeder, with these usernames: `noura` (Grade 12), `yousef` (Grade 10), `mariam` (graduate), `fahad` (current KU student) and `admin`. Their passwords are the `DEMO_STUDENT_PASSWORD` and `DEMO_ADMIN_PASSWORD` values in `.env`. Students log in at `/login`, administrators at `/admin/login`.

Sign-in is currently open: a student creates an account with a first name, last name and username, then logs in with the username alone, and the admin area opens with one click. There is no email or password check. Anyone who can reach the site can edit its data, so set `MASARI_OPEN_ACCESS=false` in `.env` before sharing or deploying it.

Tests: `php artisan test`.

## Database

Local development uses SQLite so the project runs with no setup. The schema is plain Laravel migrations and targets MySQL in deployment: set `DB_CONNECTION=mysql` and the `DB_*` values in `.env`, then migrate. Redis is optional and only for cache or sessions (`CACHE_STORE=redis`); MySQL stays the single source of truth.

## What is real and what is a preview

| Area | State |
| --- | --- |
| Accounts, onboarding, academic profile, save and resume | Working |
| Colleges, majors, careers, two-way major and career links | Working, on sample records |
| Admission calculator and results | Working rule engine on Kuwait University's published 2026/2027 weights table (college level). Grade 12 and graduates only |
| Admin: colleges, majors, careers, RIASEC review, data-update review | Working |
| Scholarships | Working list with stage filter and admin editing, on placeholder records. A record can be marked as checked only with its official page |
| Assistant guide | Working. Asks where the student is and offers the next step from their saved progress |
| Major comparison | Navigable preview on sample data |
| Interest questionnaire | Working flow with demonstration items, not the licensed O*NET content |
| Recommendations | Working pipeline with a demonstration ranker, no AI API connected. Ranked from every major with an approved profile; after a completed eligibility check, only from majors whose checked requirements are met. Grade 10 and 11: interest only, with a plan-ahead view of requirements |
| Install on a phone | Web app manifest and install button; no offline use |
| OCR, goal planning, KU data-update service | Not built; shown as planned |

Admission weights, minimums and aptitude-test eligibility come from Kuwait University publications listed in `config/masari.php` (`sources`). Majors, careers and their descriptions are still sample records (`is_sample`) and are labelled as such.

## Where things live

- `app/Services/AdmissionEvaluator.php` — deterministic eligibility checks driven by `admission_rules` rows. A missing score is never treated as zero.
- `app/Services/InterestMatcher.php` — Pearson correlation between a student's six RIASEC scores and each approved major profile. Undefined correlations return null and are never turned into a score.
- `app/Services/RecommendationService.php` — Full RIASEC recommendations: correlation, ranking and backend verification. The same inputs return the saved ranking; a completed eligibility check narrows the candidates to majors that meet it.
- `app/Services/QuickDiscovery.php` — preliminary suggestions that put interests and favourite subjects first; activities, field and a named career break ties.
- `app/Services/Assistant/` — the assistant, its allowlisted actions and the demo driver.
- `app/Services/Ranking/MajorRanker.php` — the contract the AI API client will implement. `DemoRanker` is bound in `AppServiceProvider` until then.
- `config/masari.php` — stages, streams, subject lists and questionnaire items.
- `lang/ar.json` — Arabic interface strings (English strings are the keys).
- `resources/css/app.css` — design tokens from `DESIGN.md` and the component classes.
- `database/seeders/DatabaseSeeder.php` — sample catalogue.
