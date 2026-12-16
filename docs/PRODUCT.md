# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Stack

PHP with a custom server-side structure, MySQL-backed data access, and static frontend assets for HTML/CSS/JS. No framework is currently in use.

## Users

Primary users are individuals planning events (customers) and looking for local service providers such as venues, caterers, photographers, decorators, entertainment, and dessert vendors. Secondary users are event service providers who present listings and manage bookings, and administrators (including Superadmins) who approve provider applications, approve listings, and manage admin accounts.

## Product Purpose

Salo is an event-service marketplace that helps people discover, compare, and connect with providers for celebrations and special occasions. The platform aims to make event planning simpler, more organized, and more memorable.

## Positioning

The product positions itself as a trusted discovery and booking-oriented marketplace for event services, focused on celebration planning rather than general classified listings or generic business directories.

## Operating Context

The project includes a public-facing homepage, authentication flows, and role-based PHP portals for customers, providers, and administrators, backed by a MySQL database (`salo`). Local development runs via PHP's built-in server (`php -S 127.0.0.1:8000 -t public`) across desktop and mobile breakpoints.

## Capabilities and Constraints

- Public marketing and event discovery landing page in `../public/index.php`.
- Authentication entry points (`login.php`, `register.php`, `logout.php`) in `../public/auth/`.
- Customer portal in `../public/customer/` for dashboard, event creation/management, browsing approved services, and submitting/managing bookings.
- Provider portal in `../public/provider/provider.php` for submitting service listings and confirming or canceling pending bookings.
- Admin portal in `../public/admin/admin.php` and `../public/admin/admin-management.php` for approving provider applications and service listings, plus Superadmin-only admin account creation and activation/deactivation.
- Account profile management in `../public/account/profile.php`.
- Only active listings (`LISTING.listing_status = 'active'`) from approved providers appear in service browsing.
- Database access is organized through `../config/database.php` (with schema, seed data, and migrations in `../database/`) and kept separate from frontend markup.
- Shared PHP helpers, layouts, and UI components live in `../includes/`, and frontend CSS/JS/images/fonts live in `../public/assets/`.

## Brand Commitments

The project name is Salo, and the brand is centered on celebrations, “making every occasion special,” and a warm, premium event-planning experience. Existing copy, page structure, and visual styling should be preserved unless a later product decision explicitly changes them.

## Evidence on Hand

- `../README.md` documents local setup, database migrations, Superadmin/admin bootstrapping, and the end-to-end booking workflow.
- `../public/index.php` contains the current homepage structure and copy.
- `../public/customer/`, `../public/provider/provider.php`, `../public/admin/`, `../public/auth/`, and `../public/account/profile.php` implement the live user flows.
- `../public/assets/css/style.css` and `../public/assets/js/main.js` store the site's visual styling and browser-side interaction logic.
- `../config/database.php`, `../database/schema.sql`, and `../database/seed_data.sql` define the database connection, schema, and demo records.
- `../includes/` contains reusable PHP helpers, layout partials, and UI components.
- `../scripts/create-admin.php` provides CLI admin account creation.

## Product Principles

- Keep the event-planning experience clear, warm, and premium.
- Separate frontend presentation from backend logic and data access.
- Preserve existing product identity and customer-facing experience while improving technical structure.
- Maintain a simple, maintainable PHP-based architecture for future features.

## Accessibility & Inclusion

The product should continue to use semantic HTML, visible focus states, good contrast, and responsive layouts to support accessible browsing. No product-specific accessibility requirements beyond standard web accessibility practices are currently documented.
