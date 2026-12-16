# Salo

## Run locally

1. Copy `.env.example` to `.env` and set your MySQL connection (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`), or export those environment variables.
2. Create the `salo` database and tables using `database/schema.sql`.
3. Load `database/seed_data.sql` for the local demo accounts and records.
4. If upgrading an existing older database, apply `database/migrations/add_booking_notes.sql`, `database/migrations/add_admin_account_management.sql`, `database/migrations/20261111_booking_event_images.sql`, and `database/migrations/20261113_event_visibility_invites.sql` as needed.
5. Start PHP from the project root:

   ```sh
   php -S 127.0.0.1:8000 -t public
   ```

6. Open `http://127.0.0.1:8000/`.

Event types and listing categories are inserted idempotently when the event, provider, or service pages are first used.

## Administrator access

Fresh seed installs promote the existing Avery Santos account (`admin@salo.test`) to Superadmin; no duplicate administrator is created. The seeded demo password is shared by the demo accounts and should be changed immediately outside local development.

Only a Superadmin can create or activate/deactivate administrator accounts from **Admin management** in the admin portal. For a database without a seeded Superadmin, bootstrap the first administrator from a terminal:

```sh
php scripts/create-admin.php
```

The script is CLI-only, creates an active `ACCOUNT` with the `admin` role and a related regular `ADMIN` row, and asks for a password without echoing it in an interactive terminal. Promote a trusted administrator to Superadmin directly through a controlled database operation.

## Demonstrate the booking workflow

1. Create an administrator with the command above and sign in at `/auth/login.html`.
2. Register a provider from `/auth/register.html`, then sign in as that provider.
3. Sign back in as the administrator and approve the provider application in `/admin/admin.php`.
4. Sign in as the provider, submit a service listing, then approve it in `/admin/admin.php`.
5. Register/sign in as a customer. Create a birthday event from `/customer/events.php`.
6. From your event, click **Find services** to open `/customer/services.php`, then click **Request this service** to open `/customer/book.php`, choose the event, date, start time, end time, and notes, and submit the booking request. (You can also save draft selections to an event; providers only see a booking request after you submit `/customer/book.php`.)
7. Check `/customer/bookings.php` and `/customer/events.php` as the customer.
8. Sign in as the provider to confirm or cancel the pending booking.
9. Return to `/customer/dashboard.php` or `/customer/bookings.php` to see the updated status.

Only active listings from approved providers appear in service browsing. A listing is available when its existing `LISTING.listing_status` is `active`; the schema has no separate availability field.