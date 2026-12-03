# Nook

A self-hosted book library, built to run on your phone. Upload PDF, EPUB and TXT books, read them in the built-in reader, track your progress, earn badges, and see where you stand on the reading leaderboard.

Designed for **Termux on Android**, behind a **Cloudflare tunnel**, with a single copy-paste setup command.

---

## Author

**Vaibhav** (legal name)

- GitHub: https://github.com/thisisforlearn
- Hugging Face: https://huggingface.co/neko-i-am-a-cat
- GitLab: https://gitlab.com/neko-meow

## License

**GNU GENERAL PUBLIC LICENSE, Version 3, 29 June 2007**

Copyright © 2026 Vaibhav

Full license text: [`LICENSE`](LICENSE) — also available at https://www.gnu.org/licenses/gpl-3.0.en.html

## Where to get the code

The official places where the code is available (the most up-to-date one is GitHub):

1. github: https://github.com/thisisforlearn/nook
2. gitlab: https://gitlab.com/neko-meow/nook
3. Email request (sorted by priority):
   a. nekomeowpurr@proton.me
   b. nekosite@proton.me (backup)

## One-command setup (Termux / Android)

Open Termux on your phone and paste:

```bash
curl -fsSL https://raw.githubusercontent.com/thisisforlearn/nook/main/setup-termux.sh | bash
```

What this does:

1. Updates Termux packages
2. Installs PHP, Git, zip/unzip, curl, sqlite, openssl
3. Downloads Nook from GitHub
4. Creates the SQLite database (`data/nook.sqlite3`)
5. Starts a PHP server on `http://localhost:8080`
6. Starts a Cloudflare tunnel and prints your public URL

When it finishes, you'll get a public `trycloudflare.com` URL. Open it on any device to use Nook.

## Admin account

Set `ADMIN_USERNAME` and `ADMIN_PASSWORD` in `.env` **before first run** (see `.env.example`). No default credentials are shipped — pick a strong, unique password (16+ characters). The one-command Termux setup generates one for you and prints it once.

You can change the password in **Settings**. The admin can upload books, delete any book, and open the admin dashboard.

## Features

- **Library** — browse, search and filter uploaded books (PDF, EPUB, TXT)
- **Built-in reader** — PDF viewer (PDF.js) and EPUB chapter reader with progress tracking ("read", "mark", "continue")
- **Downloads** — download any book to your device
- **User accounts** — registration, login, profile, password change
- **Badges** — earn achievements for uploading and reading books (First Upload, Collector, First Read, Finisher, Voracious Reader, Bookworm, and more)
- **Leaderboard** — see how your reading compares with other readers (books read, books finished)
- **Admin dashboard** — manage users and books
- **Self-hosted on Android** — runs in Termux, exposed via Cloudflare tunnel

## Tech

- PHP 8.3 (no framework — plain PHP, easy to self-host)
- SQLite (single database file, no database server to manage)
- PDF.js (PDF viewing)
- Vanilla HTML/CSS/JS
- Cloudflare tunnel (public URL without port forwarding)

## Project structure

```
nook/
├── setup-termux.sh     # one-command Termux setup
├── README.md
├── LICENSE             # GPL v3
├── .env.example        # environment configuration
├── schema.sql          # SQLite schema
├── src/                # PHP classes (Config, Database, Auth, Book, Reader, Badge)
├── public/             # web root
│   ├── index.php       # library home
│   ├── reader.php      # book reader
│   ├── reader/pdf.php  # PDF.js viewer
│   ├── upload.php      # book upload
│   ├── book.php        # book detail
│   ├── download.php    # file download / inline view
│   ├── login.php       # sign in
│   ├── register.php    # sign up
│   ├── profile.php     # profile, badges, uploads
│   ├── settings.php    # change password
│   ├── admin.php       # admin dashboard
│   ├── leaderboard.php # reading leaderboard
│   ├── logout.php
│   ├── delete.php
│   ├── api/progress.php# reading progress API
│   ├── css/app.css
│   └── js/app.js
├── books/uploads/      # uploaded book files
├── books/covers/       # book cover images
└── data/               # SQLite database
```

## Contributing / committing

The code can be committed through the official project links in this README:

1. GitHub.com
2. by e-mail

Priority (given):

a. nekomeowpurr@proton.me
b. nekosite@proton.me (backup)

If you want to give a suggestion for the project, you can email it to the addresses above.

## Security notes

- Passwords are hashed with `password_hash`/`password_verify`.
- Uploaded files are renamed and served only through `download.php` (no direct access).
- CSRF tokens protect state-changing forms.
- Sessions use `HttpOnly`, `SameSite=Lax` cookies.

---

Built by Vaibhav. Host your own library. Read on your own terms.
