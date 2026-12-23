<p align="center">
  <img src="View/img/logo.svg" alt="Win Wselna? logo" width="110">
</p>

# Win Wselna? – Citizen Platform for Public Services

> **"Win wselna?" (وين وصلنا؟) – "Where are we at?"**
> The question every Tunisian asks about a road under construction, a bus that never comes or a problem in the street.
> *The state in your pocket.*

![Esprit School of Engineering](https://img.shields.io/badge/Esprit-School%20of%20Engineering-E70013)
![Academic Year](https://img.shields.io/badge/Academic%20Year-2026--2027-0B2545)
![PHP](https://img.shields.io/badge/PHP-8-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-MariaDB-4479A1?logo=mysql&logoColor=white)
![HTML5](https://img.shields.io/badge/HTML5-E34F26?logo=html5&logoColor=white)
![CSS3](https://img.shields.io/badge/CSS3-1572B6?logo=css3&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?logo=javascript&logoColor=black)

---

## Table of Contents

- [Overview](#overview)
- [Features](#features)
- [Tech Stack](#tech-stack)
- [Architecture](#architecture)
- [Contributors](#contributors)
- [Academic Context](#academic-context)
- [Getting Started](#getting-started)
- [Usage](#usage)
- [Contributing](#contributing)
- [License](#license)
- [Acknowledgments](#acknowledgments)

---

## Overview

This project was developed as part of the **Web Technologies Project (PW) – 2nd Year Engineering Program** at **Esprit School of Engineering** (Academic Year 2026–2027).

**Win Wselna?** is a full-stack web platform that brings six public services together behind **one citizen account**. It answers the theme *Digital transformation, economic innovation and smart cities*, combined with artificial intelligence and sustainable development.

**The problem.** Citizens went mobile, the state did not:

- official news arrives late and is mixed with rumours;
- public projects are announced, then nobody knows where they are at;
- reclamations disappear without any follow-up, and public transport gives no live information or online tickets;
- citizens are rarely consulted, and local jobs created by public works are not visible.

**Our answer.** One website where a citizen can read verified news, follow public projects milestone by milestone, submit and track reclamations, check bus and metro lines and buy tickets online, register for public consultations and apply to jobs created by the projects near them. Every action follows the same visible path: *submit → processed by an agent → answered → done.*

**Main objective (SDG 16):** rebuild trust between citizens and institutions through transparency and traceability.

---

## Features

The platform is organised in **6 modules**, each built on **2 entities** with full **CRUD**, plus a shared **User** entity for authentication (13 tables in total).

| Module | Question it answers | Entities | Main features |
|---|---|---|---|
| **Win News** | *"What's happening today?"* | `Category` → `Article` | Articles by category, search and filters, 60-second AI summary, article linked to a project |
| **Win Projects** | *"Where is this project at?"* | `Project` → `Milestone` | Project list and details, progress bar, milestone timeline, follow a project, linked events and jobs |
| **Win Safe** | *"Who fixes this pothole?"* | `Reclamation` → `Response` | Submit a reclamation (type, location, photo), edit or cancel while *Sent*, status tracking, agent responses |
| **Win Transport** | *"Where's my bus?"* | `TransportLine` → `Ticket` | Bus, metro, train and louage lines with their status during public works, buy a ticket online with a QR code, cancel it, validation on board by an agent |
| **Win Event** | *"Can I have my say?"* | `Event` → `Participation` | Public consultations, meetings and openings, registration with capacity check, attendance |
| **Win Jobs** | *"Is there work near me?"* | `JobOffer` → `Application` | Job offers created by public projects, apply with a CV, track or withdraw an application |
| **Win Account** | – | `User` | Sign up, log in, profile, roles **Client · Agent · Admin** |

**Front office (citizen side)**
- Responsive home page with live figures, latest news, nearby projects, events and jobs
- "My space": all of the client's reclamations, tickets, registrations and applications in one place
- **3am Win**, the assistant mascot, answering in Darija, Arabic or French
- Client-side input validation on every form (required fields, email, Tunisian phone number, lengths, files, dates)

**Back office (dashboard)**
- Dashboard with KPIs, charts (reclamations received vs resolved, tickets by status) and activity per module
- One CRUD page per entity: search, filter, sortable columns, pagination, add / edit form, delete confirmation
- Reclamation detail with response thread; ticket validation panel; accept / refuse panel for applications
- Role-based navigation: **Admin** manages all content and users, **Agent** answers reclamations, validates tickets and updates milestones

---

## Tech Stack

### Frontend
- **HTML5** – semantic pages, split into reusable includes
- **CSS3** – custom design system (no framework): CSS variables, Grid, Flexbox, responsive layout
- **JavaScript (vanilla ES6)** – modals, tabs, filters, form validation, data tables, SVG charts, chat widget
- **Google Fonts** – Poppins (headings), Inter (body), Cairo (Arabic)

### Backend
- **PHP 8** – MVC architecture, template integration with `require_once`
- **MySQL / MariaDB** – relational database (InnoDB, foreign keys, `utf8mb4`)
- **XAMPP** – Apache + PHP + MySQL local server, **phpMyAdmin** for administration

### Tools
- **Git & GitHub** – version control and collaboration
- **VS Code** – development
- **UML** – use case diagrams (global + one per module) and class diagram

---

## Architecture

The project follows the **MVC (Model – View – Controller)** pattern.

```
winwselna/
├── index.php               # single entry point (front controller): index.php?action=...
├── Config/                 # database.php (constants, PDO singleton, helpers) · secrets.example.php → secrets.php (private keys, git-ignored)
├── Controller/             # AuthController · UserController · StatsController · one controller per entity (all the business logic)
│   └── event/              # Win Event tools: EventNotifier (site + mail + SMS), Mailer, SmsSender, QrCode, PdfDocument, EventDocuments
├── Model/                  # UserModel (attributes, getters/setters only)
├── View/                   # user interface (opening View/ lists only frontoffice/ and backoffice/)
│   ├── frontoffice/        # website: home, news, projects, reclamations, transport, events, jobs, login, register, account
│   │   └── includes/       # shared parts: head, spinner, navbar, footer, flash, scripts
│   ├── backoffice/         # dashboard, users, profile + one page per module entity
│   │   └── includes/       # shared parts: head, sidebar, topbar, footer, scripts
│   ├── errors/             # 403 (access denied) · 404 (page not found)
│   ├── css/                # common.css (design system) · style.css (front) · admin.css (back)
│   ├── js/                 # common.js · main.js (front) · admin.js (back)
│   ├── img/                # logo, icons, illustrations
│   └── lib/                # third-party libraries
├── cron/                   # send_reminders.php (Win Event reminders from a scheduled task, command line only)
├── storage/                # mails / SMS saved by Win Event (git-ignored, denied by .htaccess)
├── winwselna.sql           # database schema (16 tables, foreign keys)
├── winwselna-event-demo.sql # optional Win Event demo data
└── README.md
```

**Template integration.** Every page assembles the common blocks (`head`, `spinner`, `navbar`, `footer`, `scripts`) with `require_once`. Each page sets a `$page` variable so the navbar highlights the active link.

**Database (13 tables).**

```
users ─┬─< reclamations >─┬─ projects ─┬─< milestones
       │        └─< responses          ├─< articles >── categories
       ├─< tickets >── transport_lines ─┤
       ├─< participations              ├─< events ─< participations >── users
       └─< applications                └─< job_offers ─< applications >── users
```

| Link | Foreign key |
|---|---|
| Category classifies Article | `articles.category_id` |
| Article covers Project | `articles.project_id` (optional) |
| Project has Milestones | `milestones.project_id` (cascade) |
| Reclamation concerns Project | `reclamations.project_id` (optional) |
| User submits Reclamation | `reclamations.user_id` |
| Reclamation answered by Response | `responses.reclamation_id` |
| TransportLine is served / improved by Project | `transport_lines.project_id` (optional) |
| TransportLine sells Tickets | `tickets.line_id` |
| User buys Ticket | `tickets.user_id` |
| Event is about Project | `events.project_id` (optional) |
| Event receives Participations | `participations.event_id` |
| User registers (Participation) | `participations.user_id` |
| Project offers JobOffers | `job_offers.project_id` |
| JobOffer receives Applications | `applications.job_offer_id` |
| User applies (Application) | `applications.user_id` |

**Actors.** `Client` (citizen) · `Agent` (municipal agent) · `Admin` (platform administrator).

---

## Contributors

**Team Aura Nova**

| Member | Module | Entities |
|---|---|---|
| Omar Abidi | Win News | Category, Article |
| Nourelhouda Haj Mefteh | Win Projects | Project, Milestone |
| Majdi Khaldi | Win Safe | Reclamation, Response |
| Jasser Aouedi | Win Transport | TransportLine, Ticket |
| Fatma Tlili | Win Event | Event, Participation |
| Eya Sallem | Win Jobs | JobOffer, Application |

The shared `User` entity (authentication and roles) is built by the whole team.

---

## Academic Context

Developed at **Esprit School of Engineering – Tunisia**
**Web Technologies Project (PW) – 2A | Academic Year 2026–2027**

- **Theme:** Digital transformation, economic innovation and smart cities + Artificial intelligence + Sustainable development
- **Sustainable Development Goals:** SDG 16 (core) · SDG 11 · SDG 8 · SDG 9 · SDG 3 · SDG 10 · SDG 17

---

## Getting Started

### Prerequisites

- [XAMPP](https://www.apachefriends.org/) (Apache, PHP 8, MySQL / MariaDB, phpMyAdmin)
- [Git](https://git-scm.com/)
- A modern browser (Chrome, Edge, Firefox)

### Installation

1. **Clone the repository** into the XAMPP `htdocs` folder:
   ```bash
   cd C:/xampp/htdocs
   git clone https://github.com/<organisation>/Esprit-PIWEB-2A-2027-WinWselna.git winwselna
   ```
2. **Start Apache and MySQL** from the XAMPP Control Panel.
3. **Create the database:**
   * open [http://localhost/phpmyadmin](http://localhost/phpmyadmin)
   * click **Import**, choose `winwselna.sql`, then click **Go**
   * the `winwselna` database is created with its 13 empty tables and all foreign keys
4. **Configure the connection** in `Config/` (host `localhost`, user `root`, empty password by default on XAMPP, database `winwselna`).

---

## Usage

Every page goes through the single entry point `index.php?action=...` (MVC front controller).

| Page | URL |
|---|---|
| Project folder (lists `View/` and `index.php`, no redirect) | [http://localhost/winwselna/](http://localhost/winwselna/) |
| Website home page | [http://localhost/winwselna/index.php](http://localhost/winwselna/index.php) |
| Website (front office) | [http://localhost/winwselna/View/frontoffice/](http://localhost/winwselna/View/frontoffice/) |
| Back office (login required) | [http://localhost/winwselna/View/backoffice/](http://localhost/winwselna/View/backoffice/) |
| Log in (every role) | [http://localhost/winwselna/index.php?action=login](http://localhost/winwselna/index.php?action=login) |
| Sign up | [http://localhost/winwselna/index.php?action=register](http://localhost/winwselna/index.php?action=register) |
| Agent space (agent) | [http://localhost/winwselna/index.php?action=agent](http://localhost/winwselna/index.php?action=agent) |
| Dashboard (admin) | [http://localhost/winwselna/index.php?action=admin](http://localhost/winwselna/index.php?action=admin) |

* **One login page for everyone.** After login the role stored in the database decides where the user goes: `ADMIN` → dashboard, `AGENT` → "Agent space" on the website, `CLIENT` → website and "My space".
* **First administrator:** sign up normally (the role is always `CLIENT`), then in phpMyAdmin set `role = 'ADMIN'` for that user in the `users` table and log in again. That admin can then create agents and other admins in **Users & roles**.
* **Access rules:** the dashboard is for administrators only (users and every module). Agents work from their **Agent space** on the website: reclamations to answer, tickets to check on board, milestones to follow, and their own profile. Any other page answers **403 Access denied**.
* **Security:** passwords hashed with `password_hash()`, prepared statements (PDO), CSRF token on every form, `session_regenerate_id()` at login, session cookie `HttpOnly` + `SameSite=Lax`, 30-minute inactivity timeout, security headers (CSP, X-Frame-Options…), view files not reachable directly.
* PHP pages must be opened through Apache (`http://localhost/...`), not by double-clicking the file.

### Win News (Category → Article)

| Who | Page | What |
|---|---|---|
| Everyone | `index.php?action=news` | Published articles (latest one featured), live search, category filter and sort (no page reload) |
| Everyone | `index.php?action=article&id=N` | Full article: category, date, reading time, 60-second summary, linked project, more articles of the category |
| Admin | `index.php?action=admin_categories` | Categories CRUD, live search / usage filter / sort, **Export PDF** |
| Admin | `index.php?action=admin_articles` | Articles CRUD joined with category + project (cover image upload), publish / unpublish, filters (category, state, project), **Export PDF** |
| Admin | `index.php?action=admin_news_stats` | Statistics: states, per month, per category, projects covered, scheduled and latest publications |
| Agent | Agent space → *News drafts* | Write, edit and delete **drafts** (always saved as Draft); the admin reviews and publishes them. Published articles are locked for agents |

* Input checks (browser **and** server): category name 3–60 characters, unique (case ignored), description ≤ 255; article title 5–180 characters and unique, content 50–20 000 characters, existing category (required) and project (optional), cover JPG/PNG/WEBP ≤ 2 MB and ≥ 300 × 150 px.
* **Publication date set by the server:** publishing without a date = now; a future date (≤ 1 year) = scheduled article; past dates are refused; a draft has no date. Only published articles whose date is reached appear on the website (home page included).
* A category that still classifies articles cannot be deleted; deleting a project keeps its articles (link removed); deleting an article deletes its cover file (`uploads/articles/`, ignored by Git).

#### Live headlines, community and languages (advanced features)

- **Headlines** (`?action=news`): two sections, *Tunisia* and *World*, read from the public RSS feeds of 19 newspapers (`NewsFeedController::SOURCES`). No key, no quota. Refreshed when older than 15 minutes; only the title, a short excerpt and the link are stored, a click opens the article on the newspaper's website.
- **Community** (`?action=community`): citizens write (text, topic, photo), everybody logged in reacts and comments (one level of replies). A post is public only after an agent (agent space, *News & community*) or an admin (*Win News → Community*) approved it; a refusal needs a reason, sent to the author.
- **Bad words** (English, Arabic, French, Darija): `ModerationController` checks a local word list, then a Groq moderation model. If the AI does not answer, a comment is held for the staff instead of being published.
- **Languages**: English, French, Arabic (right to left) on every page, chosen with the EN / FR / ع switch. `Controller/Lang.php` translates the page as it leaves the server with `lang/strings.tsv` (English, French, Arabic, separated by tabs); `View/js/i18n.js` does the same for texts written by JavaScript. **To add a text: write it in English in the view, add its line to the file.**
- **Automatic translation** of public content (headlines, articles, projects, events, jobs, community): any element with `data-mt`. Always labelled, with *Show original*. Each text is translated once and kept in the table `translations`. `translate="no"` protects names. Reclamations and SOS messages are never sent to a translator. PDFs and emails stay in English.
- **Keys** (`Config/secrets.php`, never committed): works with the existing `GROQ_API_KEY`. Optional: `GROQ_NEWS_API_KEY` (a key of its own) and `MYMEMORY_EMAIL` (larger quota for the backup translator).
- **Database**: `sql/news_community.sql`, run automatically on first use.

### Win Projects (Project → Milestone)

| Who | Page | What |
|---|---|---|
| Everyone | `index.php?action=projects` | Project cards with live search, status / governorate filters and sort (no page reload) |
| Everyone | `index.php?action=project&id=N` | Key figures, description, milestones timeline, open jobs of the project, **PDF project sheet** |
| Admin | `index.php?action=admin_projects` | Projects CRUD (photo upload), live search / filters / sort, **Export PDF** of the list |
| Admin | `index.php?action=admin_milestones` | Milestones CRUD joined with their project, done / to do toggle, filters (project, state), **Export PDF** |
| Agent | Agent space → *Milestones* | "Mark as done" |

* **Progress is computed from the milestones** (done ÷ total) after every change; without milestones the admin types it. A project can only be *Done* at 100 %.
* Input checks (browser **and** server): title 5–150 characters, governorate from the list, budget 1 000 – 999 999 999 999 TND, progress 0–100, planned end ≥ start date, description ≤ 3 000 characters, photo JPG/PNG/WEBP ≤ 2 MB; a milestone's due date must stay between its project's start and planned end.
* Deleting a project also deletes its milestones and job offers; articles, reclamations, transport lines and events only lose the link (the confirm dialog says how many).

#### Win Projects AI (advanced feature)

1. **Delay prediction — our own machine-learning model** (`ai/`, Python 3 + scikit-learn + Flask)
   * Two Random Forests trained on 4,000 simulated past projects: the **risk of finishing late** (%) and the **expected delay in days** (→ estimated real end date), with the **main factors** of the risk. Test scores are shown on the project page (about 75 % accuracy, ROC-AUC 0.85).
   * Features computed from the database: budget, planned duration, time elapsed, progress, *behind schedule* gap, number of milestones, late milestones.
   * **Always up to date in the background**: the result is stored in `project_predictions` and recalculated as soon as a project or one of its milestones changes (admin or agent), and when project pages are opened on a new day. Only the projects whose model inputs changed are sent to the model. Optional daily refresh of everything: `C:\xampp\php\php.exe ai\refresh_predictions.php` (Windows Task Scheduler).
   * **Shown only on click**: button *Calculate the delay risk* on each public project page (animated ring gauge, estimated end, "Why?") and *AI risk* button in the admin projects table; *Calculate again* asks the model afresh. If the service is off, the last known result is shown with its date.
   * Runs locally on `http://127.0.0.1:5005` (never exposed). Without it the site works normally and says the prediction is off.
2. **AI summaries & reports — Groq API (LLM)**
   * On each project page: choose the language (**English, Français, العربية**) and ask for a short **summary** for citizens or a **full report** (overview, progress, budget, risks & delay prediction, recommendations). The AI only receives the project's real data.
   * Every text receives the **final stored prediction of our model**; the report's *Risks and delay prediction* section must state the risk %, the level, the expected delay, the estimated end vs. the planned end, the main factors and the calculation date.
   * Texts are cached in `project_ai_texts` and rewritten only when the project data or its prediction changes (saves the free quota); visitors are limited to 8 new texts / 10 min; admins can force a new version. Default model `openai/gpt-oss-120b`, with automatic fallback to other Groq models if one is retired. The report downloads as a PDF in English or French.

**Setup (each computer)**
1. Install [Python 3.10+](https://www.python.org/downloads/) (tick *Add python.exe to PATH*).
2. Double-click **`ai/setup.bat`** (private environment `ai/.venv`, libraries, simulated dataset, training), then **`ai/start-ai.bat`** and keep its window open while using the site.
3. phpMyAdmin → SQL → run **`ai/project_ai_texts.sql`** (2 tables: `project_ai_texts` and `project_predictions`).
4. Free Groq key: [console.groq.com](https://console.groq.com) → *API Keys* → *Create API Key*, then in `Config/secrets.php` (git-ignored): `define('GROQ_API_KEY', 'gsk_...');`. Optional: `define('GROQ_MODEL', '...');` if the default model is retired.

`ai/.venv/`, `ai/data/`, `ai/model/` and `Config/secrets.php` are in `.gitignore`: only the Python source code is pushed.

### Password reset by email

"Forgot password?" on the login page → enter the account email → a 6-digit code is emailed (valid 15 min, 5 tries) → enter it with the new password twice. The email is sent from a Gmail account through Gmail's SMTP server with a Google **App password** (no extra library).

1. Use a Gmail account for the team (e.g. a dedicated one) and open [myaccount.google.com/security](https://myaccount.google.com/security).
2. Turn on **2-Step Verification** (App passwords only exist when it is on).
3. Open [myaccount.google.com/apppasswords](https://myaccount.google.com/apppasswords), type a name such as `Win Wselna`, click **Create** and copy the 16-character password.
4. Copy `Config/secrets.example.php` to `Config/secrets.php` and fill `MAIL_USERNAME` (the Gmail address) and `MAIL_PASSWORD` (the App password).
5. `Config/secrets.php` is listed in `.gitignore`: it stays on your computer and is never pushed. If a password ever leaks, delete it on the App passwords page and create a new one.

### Profile photo & face login

Every role (client, agent, admin) can add, replace or remove a **profile photo** from their profile page (`users.image`, JPG/PNG/WEBP, 2 MB max). Photos are stored in `uploads/users/` (blocked by `.htaccess`, ignored by Git) and only shown to their owner and to administrators.

**Log in with my face** (login page): email + a photo taken by the camera → compared on the server with the profile photo by the [Face++](https://www.faceplusplus.com/) *Compare* API → same session as a password login. 5 attempts per 10 minutes; the camera photo is never stored.

1. Create a free account on [console.faceplusplus.com/register](https://console.faceplusplus.com/register) and confirm your email.
2. In the console: **Apps → API Key → Get API Key**, choose **Free** and create the key.
3. Copy the **API Key** and **API Secret** into `Config/secrets.php` (`FACEPP_API_KEY`, `FACEPP_API_SECRET`).
4. The free key uses the international server `api-us.faceplusplus.com` (already set in `Config/database.php`). Strictness: `FACE_THRESHOLD` (`1e-3` lenient, `1e-4` balanced, `1e-5` strict).

> Face login compares two photos only: it does not detect a printed photo held in front of the camera, so the password stays the main way to log in.

### Win Jobs (job offers → applications)

| Who | Route | What |
|---|---|---|
| Everyone | `?action=jobs` · `?action=job&id=…` | Offers whose deadline is not passed (search, contract, governorate, sort) and the detail of an offer |
| Client | `?action=job_apply&id=…` (POST) | Apply with a **CV (PDF, 2 MB max)** + a motivation (20–2000 characters) |
| Client | "My space" → *My activity* | View my CV, **edit** (motivation, new CV) or **cancel** an application while it is *Sent* |
| Admin | `?action=admin_job_offers` | Create / edit / delete offers (project, CDD/CDI, 1–500 positions, salary 460–99 999 TND, deadline today or later) |
| Admin | `?action=admin_applications[&offer_id=…]` | Applications of every offer or one offer: view the CV, accept, refuse, set back to *Sent*, delete |

* An offer is **open** while its deadline is today or later **and** accepted applications < positions. Accepting is refused when every position is filled; positions can never be set below the accepted applications.
* One application per offer per client (`UNIQUE` key). Agents and admins cannot apply.
* CVs are checked on the server (`.pdf` extension, content starting with `%PDF-`, MIME `application/pdf`, 2 MB), stored under a random name in `uploads/cvs/` (blocked by `.htaccess`, ignored by Git) and only sent by `?action=job_cv&id=…` to the owner or an admin. Deleting an offer, an application or cancelling also deletes the CV files.
* Job offers need an existing project: projects are only read from **Win Projects**.
* **Decision email:** when an admin accepts or refuses an application, the candidate automatically receives an email ("accepted" or "not selected" version, `View/emails/application-*.php`), sent with the same Gmail account as the password reset (`MAIL_USERNAME` / `MAIL_PASSWORD`). The flash message tells the admin whether the email left.

### Design: white, painted with the red of the flag

* **White** carries everything that is read. **Red** comes as touches: the flag, the top strip, buttons, links, active items, and strokes of paint. Never fill a large surface with red. Green, amber and blue are only for statuses and charts.
* **One place for the colours:** the variables at the top of `View/css/common.css` (`:root` = light, `[data-theme=dark]` = dark). Never write a colour directly in a new style: `--surface` card, `--bg` page, `--sand` / `--flag-bg` blocks, `--ink` / `--body` / `--muted` text, `--red`, `--flag`, `--flag-d` for fills with white text, `--red-t` and `--flag-t` for coloured **text**, `--ok-bg` + `--ok-t` (and warn, bad, info) for statuses. The dark mode then follows by itself.
* **Paint:** brush strokes in `View/img/paint/` used as CSS masks (`.paint`, `.p-swoosh`, `.p-blob`), so they take the colour of the theme. They paint themselves as the page scrolls.
* **Home page scene** (`View/js/hero.js`, WebGL, no library): the white disc with the crescent and the star on a painted red field, and the six services turning around it, with the drawings of `View/img/svc/`. It answers the mouse, a click on the flag, and the scroll (each service flies to its card). It lowers its own resolution on a slow computer, stops when it is not visible, and a still version replaces it without WebGL.
* **Icons:** illustrated objects in `View/img/ico/*.svg`. In PHP: `<?= ico('trash', 'ico ico-sm') ?>`; in JavaScript: `WW.icon('trash')`. Only the signs that take the colour of the text (arrow, chevron, close, menu, up) stay in `View/img/icons.svg`.
* **3am Win** (`View/js/am3.js`): one picture (`View/img/am3.webp`) bent by a WebGL shader. Put `<span class="am3"><img src="img/am3.webp" alt=""></span>` anywhere and he is alive there: he follows the mouse, blinks, sleeps after 45 seconds, closes his eyes while a password is typed. The chat tells him to think, talk, be happy or sad with the event `ww:am3`. His sentence on each page is in `includes/footer.php`.
* **Depth** (`View/js/depth.js`, website and back office): cards lean towards the mouse, the medal of the page headers is a coin (click it), and `<canvas class="flag3d">` is a flag of cloth (dashboard, agent space, citizen space). `View/js/ink.js`: on the home page the mouse paints in red.
* **Animations** stop when the system asks for less motion (on Windows: Settings > Accessibility > Visual effects, and some battery savers). The home page then shows a "Play the animations" button; the choice stays on the device.
* **Dark mode:** the moon button, on every page of the website and the back office (`View/js/theme.js`, loaded in `<head>` so that a dark page never flashes white). The choice stays on the device; light is the default.
* **Logo:** `logo.svg` (red) on white, `logo-white.svg` (white, red chechia) on dark, and the red one on a white disc over a red field.

### 3am Win — AI assistant (Groq)

The "Ask 3am Win" button on every page of the website opens a chat answered by Groq (same model as the Win Projects AI, `GROQ_MODEL`) with **its own key** `GROQ_CHAT_API_KEY` in `Config/secrets.php`, so it never uses the quota of the AI reports. It answers in English, French or Arabic (also Darija), only about the platform (other questions are politely refused), from a read-only summary of the database: open job offers, projects, upcoming events (places left, distance, weather, position on the waiting list), citizen proposals, news, transport lines and — for a logged-in client — only their own applications, reclamations, registrations, tickets, points and badges. Limits: 500 characters per question, 30 questions per hour and per citizen.

* **Buttons** under an answer (*Register*, *See my ticket*, *Add to my calendar*, *Propose this idea*) only open the page, after the server checked that the action is possible: the assistant never registers, cancels or votes itself. When something is refused it explains the rule.
* **Bad words** are refused before the AI (same list as the community). **AI down or quota reached** → the next model, then an automatic answer from the keywords of the question (`Controller/event/ChatFaq.php`), announced as such.
* **History** kept 30 days (`chat_conversations`, `chat_messages`), thumbs up / down on each answer; the admin sees the number of conversations, what is asked, and the questions without an answer in *Win Event → Statistics*.

### Win Event (events → participations, waiting list, QR tickets, reminders, statistics)

| Who | Route | What |
|---|---|---|
| Everyone | `?action=events` · `?action=event&id=…` | Upcoming / past events (search, type), details, places left, waiting list size |
| Client | `?action=event_join&id=…` → `event_register` (POST) | Registration **form** (phone, note, accessibility, up to 3 guests): a place, or the **waiting list** when the group does not fit |
| Client | `event_cancel` · `event_invite` · `event_invitation_decline` (POST) | Cancel my registration (places go to the waiting list), invite someone by email, decline an invitation |
| Client | `?action=event_ticket&id=…` · `?action=event_certificate&id=…` | My **ticket** (PDF with QR code) · my **certificate** of participation (only once attendance is confirmed) |
| Everyone | `?action=events_map` | **Map** (Leaflet + OpenStreetMap): green = places free, orange = full, grey = closed · *Near me* (GPS) or a governorate, 5 / 10 / 25 / 50 km, closest first |
| Everyone | `?action=events_calendar` | **Calendar** month / week / list (FullCalendar), my registrations highlighted |
| Client with a place | `?action=event_ics&id=…` | *Add to my calendar* (`.ics`) or Google Calendar |
| Everyone · Client | `?action=proposals` | **Proposals**: read · propose an event (2 open at most, date ≥ 14 days) and vote (one vote each, never one's own) |
| Everyone | `?action=leaderboard` | **Leaderboard** top 10 of the month, Tunisia or a governorate; my badges and history in *My space → Points and badges* |
| Admin | `?action=admin_proposals` | Accept (date, capacity, duration → the event is created) or refuse with a reason |
| Admin | `?action=admin_events` | Create / edit / cancel / delete events (point on the map, governorate, duration, outdoors, project, date ≥ 1 h from now, capacity 1–5000, no two events at the same place < 2 h apart) |
| Admin | `?action=admin_participations[&event=…]` | Participants (guests, notes), confirm attendance, **CSV** sign-in sheet |
| Admin | `?action=admin_checkin` · `?action=admin_event_stats` | **Check-in** by scanning the QR ticket (webcam, `View/lib/jsQR.js`, Apache-2.0) · statistics + *Send due reminders now* |

1. Optional demo data: import **`winwselna-event-demo.sql`** after `winwselna.sql` (accounts `admin@demo.tn`, `sarra@demo.tn`… password `Demo1234`; fixed ticket numbers listed at the top of the file).
2. **Mails**: by default `MAIL_TRANSPORT = 'file'`: every event mail (ticket PDF, waiting list, place freed, reminder, event canceled, invitation) is saved in `storage/mails/*.eml`. Add `define('MAIL_TRANSPORT', 'smtp');` in `Config/secrets.php` to really send them with the Gmail account `MAIL_USERNAME` / `MAIL_PASSWORD`.
3. **SMS**: same messages saved in `storage/sms/*.txt` (`SMS_TRANSPORT = 'file'`). `'twilio'` + `TWILIO_SID` / `TWILIO_TOKEN` / `SMS_FROM` in `Config/secrets.php` really sends them; `'off'` disables SMS.
4. **Reminders** of the day before are sent automatically while the site is used (checked every 10 minutes), by the *Send due reminders now* button, or by a scheduled task running `php cron/send_reminders.php` (set `APP_URL` for the links).
5. **Advanced features, no new key and nothing to pay.** The tables are created by themselves on the first page (`Config/schema-event.php` runs `sql/event_advanced.sql`).
   * **Same place** = same name or less than 100 m apart. Events created before this version have no position: edit them once to put them on the map.
   * **Calendar files**: `invite.ics` is attached to the confirmation (not on the waiting list), sent again with the same UID and a higher SEQUENCE when the date or place changes, and canceled in the calendar when the registration or the event is.
   * **Weather** (Open-Meteo): outdoor events only, checked 48 h before. Rain ≥ 10 mm or ≥ 70 %, ≥ 38 °C or wind ≥ 50 km/h → red alert and notification to the admin: keep, change the date or cancel. The citizens read it in their reminder. No answer from the service blocks nothing.
   * **Proposals**: 20 votes → decision of the admin; not reached in 30 days → expired. For a demo, `define('PROPOSAL_VOTES', 3);` in `Config/secrets.php`.
   * **Points**: +30 proposal accepted, +10 attended, +5 vote for an accepted proposal, −2 canceled less than 24 h before, −5 absent; never below 0, each action counted once. 5 badges, never lost.
6. **Scanning with a phone**: set `APP_URL` to the address of the PC (e.g. `http://192.168.1.20/winwselna/`) so the QR codes point to it.

### Win Safe (Reclamation → Response)

- **Citizen** (`index.php?action=reclamations`): submit a reclamation (type, location, description, optional project, optional photo), follow it with live search / filters / sort, read the responses, edit or cancel it while it is still *Sent* and unanswered.
- **Agent** (agent space, tab *Reclamations*): open reclamations (SOS first), answer with a message + new status (*In progress* / *Done*), edit or delete his own responses while the reclamation is not *Done*.
- **Admin** (back office *Win Safe → Reclamations / Responses*): statistics, full CRUD of both entities, PDF export of the filtered list.
- Rules: first response → *In progress*; *Done* needs ≥ 1 response; no answer on a *Done* reclamation; last response deleted → back to *Sent*; no duplicate open reclamation (same type + location); 5 open reclamations max per citizen.
- Photos are stored in `uploads/reclamations/` (blocked by `.htaccess`, ignored by Git) and served only to the citizen, agents and admins.

#### SOS (advanced feature) — `index.php?action=sos`

| Who | What |
|---|---|
| Everybody (visitors too) | the GPS finds where you are → the **3 closest hospitals** and **3 closest police / Garde nationale posts** (distance, ≈ time by car, phone when known, directions) on a map, and the **national numbers** (190 SAMU · 197 Police · 198 Protection civile · 193 Garde nationale) with the one to **call first** highlighted |
| Client | **Alert the agents**: what is happening (medical, danger, fire, accident, other) + a few words + phone to call back → an SOS reclamation + a row of `sos_alerts`; every admin and agent is notified at once. The position keeps updating while the page is open; the client sees who handles it and the agents' messages, and presses **I'm safe** when it is over |
| Agent | agent space → tab **Reclamations** (opened automatically while an alert has nobody on it): live map of the citizen, coordinates (copy / open in Maps), address, **tap-to-call the citizen**, the numbers to call, closest hospital and police with phone and route to the citizen, AI brief · **I'm handling it** · answer with the usual *Respond* |
| Admin | back office **Reclamations**: the same panel at the top of the page |
| Admin + agent | **bell** in the topbar / navbar, polled every 10 s: banner + sound + blinking tab title on a new SOS (the poll does not keep the session alive: after 30 min of inactivity the bell turns off and says so) |

- **AI** (Groq, same key as the chatbot): reads only the citizen's words (never the name, phone or position) → category, severity 1–5, the number to call first *among the fixed list*, 3–5 first steps in the citizen's language (Darija, Arabic, French, English), one-line brief for the staff. Severity follows written rules per level (5 = life-threatening, e.g. unconscious, not breathing, weapon, fire with people inside · 4 = urgent, someone hurt or in danger · 3 = serious, no one hurt · 2 = low · 1 = not an emergency); a vague or very short message ("Help") is never rated below the category's default. When a model hits its rate limit, the next one answers. Without words or without an answer from the AI, fixed rules give the same fields. The alert is always sent **before** the AI and the address are asked for.
- **The emergency numbers are fixed in `SosController::NUMBERS`** (checked against the French, UK and Swiss foreign ministries' travel advice), never written by the AI. 193 replaces 197 when no town police station is within 5 km.
- **Places**: `storage/sos/places.json`, a snapshot of OpenStreetMap (130 hospitals / clinics, 284 police and Garde nationale posts in Tunisia; © OpenStreetMap contributors, ODbL). Address: OpenStreetMap Nominatim. Map: Leaflet 1.9.4 + OpenStreetMap tiles.
- **Database**: table `sos_alerts`, created automatically on first use (or run `sql/sos_alerts.sql`). Rules: one active alert per citizen (sending again updates it) · an SOS reclamation cannot be edited or canceled by the citizen · the alert ends when its reclamation is *Done*.
- **GPS** needs `https` or `localhost`; a computer only gives an approximate position (Wi-Fi / IP), so the person can drag the red dot or tap the map.

### Win Transport (`TransportLine` → `Ticket`)

| Who | Page | What |
|---|---|---|
| Everybody | `index.php?action=transport` | lines with status, route, fare, frequency · live search, filters (type, status, governorate), sort |
| Client | same page, block **My tickets** | buy a ticket (date + passengers, total computed by the server, QR code), change it, cancel it, remove a canceled one |
| Admin | `admin_lines` | CRUD of the lines, statistics (by type, by status, top lines by revenue), live search / sort, **Export PDF** |
| Admin | `admin_tickets` | sell a ticket for a client, edit, delete, statistics (per month, by status, revenue), **Export PDF** |
| Agent | agent space `index.php?action=agent` → tab **Tickets** | type / scan the QR code (or click *Validate* on a ticket of today) → the ticket becomes **used** (valid + today + line not suspended) |
| Admin | `admin_tickets` → *Check a ticket on board* | same check from the back office |

Business rules: unique line name per governorate · departure ≠ arrival · fare 0.100–100 TND · a suspended line sells no ticket and suspending it cancels its upcoming valid tickets · a line with upcoming valid tickets cannot be deleted · travel date from today to +60 days · 1–10 passengers · one valid ticket per client, line and day · a used ticket can never be reused or modified.


---

## Contributing

1. **Fork** the repository.
2. Create a branch for your feature:
   ```bash
   git checkout -b feature/module-name
   ```
3. Commit your changes with a clear message:
   ```bash
   git add .
   git commit -m "Add CRUD for reclamations"
   ```
4. Push the branch:
   ```bash
   git push origin feature/module-name
   ```
5. Open a **Pull Request** describing what you changed.

Each team member works on the branch of their own module; changes to shared files (`includes/`, `css/common.css`, `User`) are discussed with the team first.

---

## License

This project was developed for **educational purposes** at **Esprit School of Engineering**.
It is distributed under the **MIT License** – you can use, modify and share the code as long as the original copyright notice is kept. See the `LICENSE` file for details.

---

## Acknowledgments

- **Esprit School of Engineering** – for the Web Technologies project framework and supervision
- Our **tutors and teachers** of the Web Technologies module for their guidance
- The open-source community: Google Fonts, PHP, MariaDB, XAMPP
- Every citizen who has ever asked *"win wselna?"* – this project is for you

---

<p align="center"><b>Team Aura Nova · Esprit School of Engineering · 2026–2027</b><br><i>الدولة في جيبك – The state in your pocket</i></p>
