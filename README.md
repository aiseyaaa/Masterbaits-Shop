# Master Bait's Tackle — PHP + MySQL backend

This turns the original static/localStorage prototype into a real app backed by
MySQL, with a small PHP API in between.

## What changed

- **`database/schema.sql`** — the full MySQL schema (customers, admins, categories,
  products, orders, order_items, cart_items, site_content) with your existing
  catalog, sample orders, and homepage copy pre-loaded as seed data.
- **`api/*.php`** — a small JSON API that the front-end now calls instead of
  reading/writing `localStorage`.
- **`login.html`, `baitworks-tackle-shop.html`, `customer-dashboard.html`,
  `admin-dashboard.html`** — updated to call the API with `fetch()` instead of
  using hardcoded arrays and `localStorage`.
- `index.html` is unchanged (it's just static marketing content/links).

Passwords are hashed with PHP's `password_hash()` / `password_verify()` — never
stored in plain text. Orders are re-priced server-side from the database, so a
customer can't tamper with prices from the browser. All admin-only actions
require an active admin session; all writes use prepared statements.

## 1. Create the database

```sql
CREATE DATABASE masterbaits CHARACTER SET utf8mb4;
```

Then import the schema (creates tables + seed data):

```bash
mysql -u root -p masterbaits < database/schema.sql
```

## 2. Configure the API's database credentials

Edit `api/config.php`:

```php
return [
    'host'    => '127.0.0.1',
    'port'    => 3306,
    'dbname'  => 'masterbaits',
    'user'    => 'root',       // <-- change this
    'pass'    => '',           // <-- change this
    'charset' => 'utf8mb4',
];
```

## 3. Serve the project through PHP

The HTML pages are static files, but they call `api/*.php` on the **same
origin**, so everything needs to be served by one PHP-enabled web server
(so the session cookie used for login works). Two easy options:

**Local testing (PHP's built-in server):**
```bash
cd Masterbaits-and-Tackles
php -S localhost:8000
```
Then open `http://localhost:8000/index.html`.

**Real hosting (Apache/Nginx + PHP-FPM, or shared hosting like cPanel):**
Just upload the whole folder (HTML files + `api/` + `database/`) to your web
root. Make sure PHP 8.0+ and the `pdo_mysql` extension are enabled (they are
on almost all PHP hosting by default).

> Don't open the HTML files directly with `file://` — the API calls need a real
> HTTP server (even a local one) to work, and session cookies won't survive a
> `file://` page anyway.

## 4. Set up email (verification + password reset codes)

Sign-up now requires confirming a 6-digit code sent by email, and anyone who forgets
their password can request a reset code. Edit the `mail` block in `api/config.php`:

- `driver => 'log'` (default): nothing is sent; each email is written to
  `api/mail-outbox.log` so you can copy the code while testing on localhost.
- `driver => 'smtp'`: sends through an SMTP server. Gmail example: turn on 2-Step
  Verification, create an **App password**, then set `username`, `password`
  (the app password) and `from_email` to that Gmail address (port 587 + `tls`).
- `driver => 'mail'`: PHP's `mail()`; only works if the host has sendmail configured.

**Existing database?** Run `database/migration_email.sql` once (existing customers are
marked verified so they can keep logging in). Fresh installs just import `schema.sql`.

## 5. Log in

`login.html` is now the single login for **both customers and admin**. Whoever signs in
is sent to the right place automatically (admins -> `admin-dashboard.html`, customers ->
the shop). The separate admin login form and `api/admin_login.php` are gone.

- Default admin: `owner@masterbaitstackle.ph` / `admin123`. **Change this password**, and
  set the admin email to a real inbox so "Forgot password?" can reach you:
  ```sql
  UPDATE admins SET email = 'you@yourdomain.com' WHERE email = 'owner@masterbaitstackle.ph';
  ```
  Then use "Forgot password?" on the login page to set a new password.

## API overview

All endpoints live under `/api` and return JSON. Session cookies (PHP's
built-in session) track whether a request is coming from a guest, a logged-in
customer, or a logged-in admin.

| Endpoint | Method | Who | What |
|---|---|---|---|
| `register.php` | POST | anyone | create a customer account and email a verification code |
| `verify_email.php` | POST | anyone | confirm the emailed code, activates the account and logs in |
| `resend_code.php` | POST | anyone | re-send the verification code (60s cooldown) |
| `login.php` | POST | anyone | login for customers **and** admin (returns `role` + `redirect`) |
| `forgot_password.php` | POST | anyone | email a password-reset code |
| `reset_password.php` | POST | anyone | check the code and set a new password |
| `logout.php` | POST | anyone | clears the session |
| `me.php` | GET | anyone | who's currently logged in (`guest`/`customer`/`admin`) |
| `products.php` | GET | anyone | list the catalog |
| `products.php` | POST/PUT/DELETE | admin | add/edit/delete a product |
| `categories.php` | GET | anyone | list categories |
| `categories.php` | POST/PUT/DELETE | admin | add/rename/delete a category |
| `orders.php` | GET | customer (own orders) / admin (all orders) | order history |
| `orders.php` | POST | anyone (guest checkout allowed) | place an order |
| `orders.php` | PUT | admin | update an order's status |
| `profile.php` | GET/PUT | customer | view/update saved profile & address |
| `cart.php` | GET/POST/DELETE | customer | server-side cart, synced across devices |
| `content.php` | GET | anyone | homepage copy |
| `content.php` | PUT | admin | edit homepage copy |

## Notes / things you may want to extend later

- Guest checkout works (no account needed to buy), matching the original
  prototype's "shop as a guest" flow — those orders just have no `customer_id`.
  A logged-in customer's cart also now lives in the `cart_items` table instead
  of `localStorage`, so it follows them between devices.
- Codes are 6 digits, expire after 10 minutes (`code_ttl_minutes`), are stored hashed,
  and lock after 5 wrong tries.
- The admin category delete blocks removal while any product still uses that
  category (same rule as before, just enforced server-side now).
- If you deploy behind HTTPS, consider setting the `secure` flag on the session
  cookie in `api/bootstrap.php` (`session_set_cookie_params`).


## Payments, stock and orders (PayMongo)

1. **Existing database:** run `database/migration_payments.sql` once (keeps your products, images and orders). Fresh installs just import `schema.sql`.
2. **Test mode first.** In your PayMongo dashboard (Developers) copy the *test* secret key (`sk_test_...`) into `api/config.php` under `paymongo`, then set `'enabled' => true`.
3. **Webhook (needs a public https address).** Create a webhook pointing to `https://YOUR-DOMAIN/api/paymongo_webhook.php` for the event `checkout_session.payment.paid`, and paste its secret (`whsk_...`) into `webhook_secret`. On localhost the site instead checks the payment when the customer returns from PayMongo, so you can test without a webhook.
4. Stock is taken when an order is placed (only if enough is left), returned when an order is cancelled or an online order isn't paid within `pending_minutes`, and taken again if a cancelled order is reopened.
5. Online orders can only be moved to Processing/Shipped/Completed after they are paid (or you press *Mark as paid*). Cash on delivery orders are marked paid when you complete them. Refunds are done in the PayMongo dashboard.
6. Set `'cod_enabled' => false` to accept online payment only.

7. Order numbers look like `MBT-2610001`: MBT, then year (26), month (10), and the order count of that month (001). Old orders keep their old numbers; run `database/renumber_orders.sql` once if you want them converted too.


## Messages & notifications

Customers can message the shop (optionally about one of their orders) and everyone gets a bell with updates.

1. **Existing database:** run `database/migration_messages.sql` once (adds the `messages` and `notifications` tables; nothing else is touched). Fresh installs just import `schema.sql`. Until you run it, the site works exactly as before and the bell stays empty.
2. **Customers:** *My account → Messages*, or the "Message us about this order" link on any order. **Admin:** the *Messages* tab shows every conversation (unread ones get a badge); from an order's detail window, *Message customer* opens that customer's chat. Guest orders have no account, so they can't be messaged.
3. **The bell** (next to the dark-mode toggle, only when logged in) lists: order placed / being prepared / shipped / delivered / cancelled, payment received or refunded, and new messages. Admin's bell also gets *new order* and *order paid* (online). Clicking one opens the right page. The page checks for news every 15 seconds; there is no email or push yet.
4. If you press *Undo* in the admin Orders list right after moving an order, the customer's unread notice for that step is withdrawn rather than sending a second, confusing one.

New files: `api/messages.php`, `api/notifications.php`, `api/notify.php`, `js/notify.js`, `js/chat.js`, `css/chat.css`.

| Endpoint | Method | Who | What |
|---|---|---|---|
| `messages.php` | GET / POST / PUT | customer (own chat) / admin (all chats) | read, send, mark as read |
| `notifications.php` | GET / PUT | customer / admin | the bell: list, unread counts, mark read |

### Chat bubble (home page and shop)

`js/chat-widget.js` adds a messages icon in the header (next to the bell) and a minimizable chat bubble at the bottom-right of `index.html` and `baitworks-tackle-shop.html`. Logged-in customers chat with the shop right there (it remembers whether you left it open or minimized, and shows an unread badge while minimized); guests see a "log in to chat" prompt; the admin doesn't see it (they use the Messages tab). It uses the same conversation as *My account → Messages*. No new database changes.

## Customer confirms delivery ("Order received")

When you mark an order **Completed**, the customer sees *"The shop marked this order as delivered. Did it arrive?"* with an **Order received** button (and "I haven't received it", which opens a message about that order). Pressing it records the date, and you get a notification. In *Orders*, completed orders show **Awaiting customer** or **Customer received it** with the date. Moving the order away from Completed clears the confirmation.

**Existing database:** run `database/migration_received.sql` once. New file: `api/confirm_receipt.php`. Guest orders (no account) can't be confirmed. The order stays "Completed" either way; the confirmation is an extra record, not a new status. Cash-on-delivery orders are still marked paid when you press Completed.

## Order, payment and message emails

Customers now get an email when their order is **placed**, **shipped**, **delivered** or **cancelled**,
and when a payment is **received** or **refunded**. The shop (every admin account's email) gets an email
for each **new order** and each **online payment**. New chat messages are emailed to the other side too
(at most one email per conversation every 10 minutes, so a back-and-forth doesn't flood anyone's inbox).

- Run `database/migration_email_outbox.sql` once on an existing database.
- Emails are saved in the `email_outbox` table and sent right after the page responds, so checkout and the
  admin buttons never wait for Gmail. A failed send is retried (up to 5 times, with growing pauses).
- Check `email_outbox` any time: `status` is `sent`, `queued` (retrying) or `failed`, and `last_error` says why.
- Want the shop emails to go to specific inboxes? Add `'admin_emails' => ['you@gmail.com']` inside the `mail`
  block of `api/config.php`. Otherwise they go to every address in the `admins` table, so set the admin
  email to a real inbox (see section 4).
- Same email settings as the verification codes (`mail` block in `api/config.php`).

## Customer cancellation

A customer can cancel their own order from **My account > Order history** while it is still **pending**
(before you press "Start processing"). They pick a reason (and may add a note).

- The items go back into stock automatically, and the customer gets a confirmation email.
- You get a bell notification and an email with the reason. If they had already **paid online**, it is
  flagged **refund needed**: refund it in PayMongo, then mark the order refunded.
- Once an order is **processing**, the customer sees **Want to cancel? Message us** (opens a chat about that
  order). Once it has shipped it can't be cancelled.
- If a customer cancels an unpaid online order and then pays on the PayMongo page anyway, the order **stays
  cancelled** and both of you are told a refund is due (it does not quietly reopen).
- In the admin, cancelled orders show **Customer cancelled** and the reason. If an order was changed by
  someone else a moment ago (for example the customer cancelled while you pressed Accept), the admin
  button is refused with a "refresh" message instead of overriding it.
- Run `database/migration_cancel.sql` once on an existing database.

