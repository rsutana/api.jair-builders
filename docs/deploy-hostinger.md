# Going live on Hostinger (Premium plan)

For whoever puts Jair Builders IMS on the server. `ims.example.com` stands for your own address; replace it everywhere.

Web app and API share one address. Only `public_html` can be reached from the internet; Laravel, its passwords and the backups sit next to it:

```
~/domains/ims.example.com/
├── public_html/   web app, index.php, .htaccess
└── ims-app/       Laravel, .env, storage (logs, backups)
```

## 1. Prepare in hPanel

- [ ] Add `ims.example.com` as **a website of its own**, not as a subdomain folder inside another site. A subdomain folder lies inside the other site's `public_html`, and then `ims-app` would too.
- [ ] Turn on SSL and wait until `https://ims.example.com` opens.
- [ ] PHP configuration: version **8.5**; extensions `pdo_mysql`, `mbstring`, `fileinfo`, `zip`.
- [ ] Create a MySQL database and a user for this app only, with a long random password.
- [ ] Create a mailbox for password reset links and turn on SPF and DKIM for the domain.
- [ ] Turn on SSH and add your public key. Turn on two-factor sign-in for the Hostinger account itself: whoever gets into it has everything.

## 2. Build

On your computer, with `pnpm dev` stopped:

```bash
cd api.jair-builders
node deploy/hostinger/build.mjs
```

It writes `build/hostinger/public_html` and `build/hostinger/ims-app`. Your local `.env`, logs and backups are not included.

## 3. First upload

hPanel → SSH Access shows user, host and port.

```bash
rsync -az -e 'ssh -p PORT' build/hostinger/ims-app build/hostinger/public_html USER@HOST:domains/ims.example.com/
```

Then on the server (`ssh -p PORT USER@HOST`):

```bash
cd ~/domains/ims.example.com/ims-app
php -v                                   # must say 8.5; if not, use the full path, probably /opt/alt/php85/usr/bin/php
cp .env.production.example .env
nano .env                                # address, database, mailbox
chmod 600 .env
php artisan key:generate --force         # keep a copy of APP_KEY in a password manager
php artisan migrate --force
php artisan db:seed --force              # settings and the walk-in customer; in production it creates no people
php artisan users:create-owner           # asks for name, password and PIN
php artisan config:cache && php artisan route:cache && php artisan event:cache
```

Don't use `php artisan optimize`: it stops because this app has no views.

## 4. Cron jobs

hPanel → Advanced → Cron Jobs, both every minute (`* * * * *`):

```
cd ~/domains/ims.example.com/ims-app && php artisan schedule:run
cd ~/domains/ims.example.com/ims-app && php artisan queue:work --stop-when-empty --max-time=55 --tries=3
```

The first releases held sales at night and deletes backups after 7 days. The second makes the backups people start in the app. Use the same `php` path as in step 3.

- [ ] `php artisan schedule:test --name=exports:prune` finishes without an error. If it complains about `proc_open`, ask Hostinger to allow it: without it, neither nightly job runs.

## 5. Check before anyone uses it

| Do this | Expect |
|---|---|
| Open `http://ims.example.com` | Goes to `https://` |
| Open `/.env`, `/index.php.bak`, `/../ims-app/.env`, `/ims-app/.env` | Never the contents of a file: refused, or the sign-in page |
| If the account has other websites: `https://other-site/ims-app/.env` and `https://other-site/ims.example.com/ims-app/.env` | 403 or 404 |
| `curl -sI https://ims.example.com/login` | `content-security-policy`, `strict-transport-security`, `x-frame-options: DENY` |
| `curl -s https://ims.example.com/api/v1/nothing` | A short message, no file names or code (debug is off) |
| Sign in, reload the page | Still signed in |
| Sign in once with a wrong password, then `tail -1 storage/logs/security-*.log` | **Your own public IP address.** If it is an address of Hostinger or of a CDN, all visitors look like one: 50 wrong passwords by anyone lock everybody out, and time records show the wrong address. Set trusted proxies in `bootstrap/app.php` to that provider's published ranges first |
| Phone: sign in with number and PIN, clock in | Asks for location, then works |
| "Forgot password?" | Mail arrives within 2 minutes, not in spam |
| Ring up a sale, print the receipt, void it | Works, and the browser console (F12) shows no "Content Security Policy" error |
| Settings → Backups → Start export | Ready within 2 minutes |

LiteSpeed, Hostinger's web server, could not be tested beforehand. The same files were tested on Apache.

## 6. Updating

```bash
# on the server: back up first (asks for the database password), then close the shop for a minute
cd ~/domains/ims.example.com/ims-app
mysqldump -u DB_USER -p DB_NAME | gzip > ~/before-update-$(date +%F-%H%M).sql.gz
php artisan down

# on your computer
node deploy/hostinger/build.mjs
rsync -az --delete --exclude=/.env --exclude=/storage/ -e 'ssh -p PORT' build/hostinger/ims-app/ USER@HOST:domains/ims.example.com/ims-app/
rsync -az --delete --exclude=/.well-known/ -e 'ssh -p PORT' build/hostinger/public_html/ USER@HOST:domains/ims.example.com/public_html/

# on the server
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan event:cache
php artisan up
```

Always upload both folders of the same build: `.htaccess` holds fingerprints of the page's scripts, and a page from another build stays blank.

## 7. Keeping it safe

- Monthly: `composer audit` in the API and `pnpm audit` in the web app, or let the weekly GitHub run do it; update and upload again.
- Weekly: copy a database backup off the server, and once per quarter try to restore one. A backup never tried is a hope.
- When someone leaves: Users & settings → Users → deactivate. That ends their sessions.
- The Owner's phone or computer is lost: change the password and the PIN. That signs out every other device.
