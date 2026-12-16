---
target: public/index.php
total_score: 23
max_score: 40
na_heuristics: 
p0_count: 0
p1_count: 3
target_identity: "file:/Users/mrsncl/Downloads/evenTo/public/index.php"
target_fingerprint: "sha256:5bd02e1b18a431e537930802072a31a85c4c4f196443f15bdefcce0d189619d8"
target_path: /Users/mrsncl/Downloads/evenTo/public/index.php
timestamp: 2026-11-23T20-03-59Z
slug: public-index-php
---
Method: dual-agent (A: 861efccd-c8af-4857-8782-3f461dd810d0 · B: 28e18487-39c0-47ac-a12f-9c3112dd84a4)

## Design Health Score

| # | Heuristic | Score | Key Issue |
|---|-----------|-------|-----------|
| 1 | Visibility of System Status | 2 | `[data-service-feedback]` renders above Band 1 (off-screen when adding a service from Band 2); modal loading lacks `aria-busy` |
| 2 | Match Between System / Real World | 3 | Clear celebration copy, but logged-in providers/admins see guest customer-acquisition copy |
| 3 | User Control and Freedom | 3 | Modals/drawer support `Esc` and overlay close; guest mobile (`<=900px`) hides `.nav-links` with no toggle, and sticky `.logged-hero` CTA stays focusable behind bands |
| 4 | Consistency and Standards | 2 | Guest cards link to `?category_name=...` while logged-in chips use `?q=...`; `Runtime` overrides `Fraunces` on all H1/H2s; `event_card.php` skips `<h3>` to `<h4>`; logged-in footer keeps `#categories`/`#how-it-works` |
| 5 | Error Prevention | 3 | Delete modal warns about active bookings; "Add to event" disables already-added events and empty submits |
| 6 | Recognition Rather Than Recall | 2 | `navbar_customer.php` hides `.customer-primary-links` on `index.php`, forcing desktop customers into a hamburger drawer |
| 7 | Flexibility and Efficiency | 2 | Quick "Add to event" modal is helpful, but there is no inline search/filter and 4-column cards wrap buttons tightly |
| 8 | Aesthetic and Minimalist Design | 3 | Cohesive warm palette and editorial rhythm; weakened by `Runtime` overuse on H2s, cramped 2-button card footers, and decorative `.hero-badge` |
| 9 | Error Recovery | 2 | Modal shows `role="alert"` errors, but Band 3's empty state offers no recovery CTA |
| 10 | Help and Documentation | 1 | No FAQ, help link, or explanation of booking requests, *Open* vs *Private* events, or approval states |
| **Total** | | **23/40** | **Acceptable — Solid visual foundation with key navigation, feedback, and hierarchy gaps** |

## Design Specificity Verdict

**Partially authored for Salo, but structurally generic in the guest view.**

**LLM assessment:** The warm cream (`#faf7f2`), wine (`#5d2d39`), and blush (`#f5ebe4`) palette, arched photo framing (`border-radius: 180px 180px 18px 18px` and the 3-arch customer hero triptych), and celebration categories (*Venues, Catering, Photography, Decoration, Entertainment, Cakes & Desserts*) give the page genuine event-planning warmth. However, the guest view follows a standard marketplace template (50/50 split hero, 6-icon grid, horizontal card rail, 3 numbered steps, dark CTA banner), and the decorative `.hero-badge` offers generic tagline copy instead of product-specific proof.

**Deterministic scan:** `impeccable detect --json public/index.php` exited with code `2` and reported **8 findings** (7 warnings, 1 advisory):
- **Confirmed / True signal:** `overused-font` (`Fraunces` loaded in `public/index.php:118` and set as `--font-heading` in `style.css:11`) and `cream-palette` (`#faf7f2` / `rgb(250, 247, 242)` in `style.css:15`). Note: Assessment A also caught that `style.css:4198-4209` overrides `Fraunces` with `Runtime` across all H1/H2s, compounding the typographic issue.
- **Context notes:** `flat-type-hierarchy` (advisory) flags `.category-card h3` at `13px` vs `16px` body (`style.css:516`); `cramped-padding` flags `section.featured` because horizontal inset comes from the inner `.container`; `nested-cards` flags `article.listing-card` / `div.empty-state-block` inside `section.featured`.
- **False positives (2):** `low-contrast` on `section.provider-cta` (`1.1:1` / `1.3:1`) mis-sampled a light `#f7efe9` ancestor tint instead of the actual dark wine gradient (`#442229` to `#4f252e` in `style.css:787-821`), which has high contrast with white/`#e5d5d2` text.

**Visual overlays:** Skipped (no reliable user-visible overlay available). Sandbox loopback restrictions (`127.0.0.1:8011` connection refused/EPERM) and lack of mutable browser `<script>` injection prevented live overlay capture; CLI `impeccable detect` and direct source inspection were used as fallback.

## Overall Impression
Salo's homepage has a warm, celebration-appropriate aesthetic and a thoughtful "Add to event" modal flow, but its UX breaks down around navigation consistency, off-screen confirmation feedback, and visual density in the logged-in hub. Fixing the broken/hidden navigation and tightening the card and typographic hierarchy will make the experience feel far more cohesive and reliable.

## What's Working
1. **Warm editorial palette & arched framing:** Alternating ivory/blush/warm bands paired with arched hero photography create an inviting, occasion-focused mood.
2. **Low-friction "Add to event" modal:** Fetching `available-events.php` into a native `<dialog>` with disabled `"Already added"` states lets customers attach services to events without leaving the page.
3. **Destructive-action safeguard & motion respect:** `confirm_modal.php` warns about active bookings before archiving an event, and `style.css`/`main.js` honor `prefers-reduced-motion`.

## Priority Issues

- **[P1] Dead footer anchors, missing guest mobile nav, and role-mismatched homepage for providers/admins**
  - **What:** At `<=900px`, `.nav-links` is hidden (`style.css:879-881`) with no mobile toggle for guests. Logged-in users still see `#categories` and `#how-it-works` in the footer even though those sections are omitted, and logged-in `provider` or `admin` users on `public/index.php` see guest customer-acquisition copy.
  - **Why it matters:** Mobile guests lose section navigation, logged-in users hit dead links, and providers/admins are treated like unauthenticated prospects.
  - **Fix:** Add a mobile nav toggle for guests at `<=900px`; update logged-in footer links to valid routes (e.g., `/customer/services.php`); and render a role-appropriate hero or redirect CTA for `provider` and `admin` sessions.
  - **Suggested command:** `$impeccable harden`

- **[P1] Off-screen confirmation feedback when adding services from Band 2**
  - **What:** `[data-service-feedback]` sits at the top of `.logged-home-bands` (`public/index.php:184`), above Band 1 (*Your events*). Submitting *Add to event* from Band 2 renders the success banner and `"View event"` link above the viewport.
  - **Why it matters:** Customers miss confirmation and the next-step link, creating uncertainty about whether the service was added.
  - **Fix:** Render `[data-service-feedback]` as a fixed bottom toast/banner (or place a live feedback region at the top of Band 2) so confirmation appears in the active viewport.
  - **Suggested command:** `$impeccable clarify`

- **[P1] Logged-in desktop navigation hidden in drawer & inconsistent category query parameters**
  - **What:** `includes/layout/navbar_customer.php:75` hides `.customer-primary-links` on `index.php`, leaving only a hamburger icon and `Log Out` on desktop. Logged-in `.category-chips` link to `/customer/services.php?q=...` while guest `#categories` link to `?category_name=...`.
  - **Why it matters:** Hiding primary destinations (`My Events`, `Explore Services`, `My Bookings`) increases recall load, and inconsistent query params produce different filtering results.
  - **Fix:** Keep the primary customer links visible in the desktop header on `index.php`, and standardize category links to `?category_name=...`.
  - **Suggested command:** `$impeccable layout`

- **[P2] Cramped 4-column service cards & prominent destructive Delete buttons on homepage**
  - **What:** `.home-services-grid` squeezes price + two full buttons (`View details` and `Add to event`) into 4 narrow columns, while Band 1 puts bright `.btn-destructive` `Delete` buttons on every event card.
  - **Why it matters:** Two full-padding buttons wrap tightly in narrow cards, and prominent `Delete` buttons on the homepage add visual noise and accidental-deletion anxiety.
  - **Fix:** Switch to a 3-column grid (or demote `View details` to a text link) and move `Delete` off the homepage event card footer into `event-detail.php` or an overflow menu.
  - **Suggested command:** `$impeccable quieter`

- **[P2] Display-font overuse (`Runtime` overriding `Fraunces`) & skipped heading levels**
  - **What:** `style.css:4198-4209` overrides `--font-heading` (`Fraunces`) with `--font-brand` (`Runtime`) on all H1/H2s, and `includes/components/event_card.php:60` uses `<h4>` under `<h2>`, skipping `<h3>`.
  - **Why it matters:** Using the logo wordmark font on every section heading flattens typographic hierarchy, and skipped heading levels break screen-reader outlines.
  - **Fix:** Reserve `Runtime` for the Salo brand mark (and optionally hero H1), restore `Fraunces` (or a stronger editorial serif) for section `<h2>`s, and change `.event-card-title` from `<h4>` to `<h3>`.
  - **Suggested command:** `$impeccable typeset`

## Persona Red Flags
- **Jordan (First-Timer):** Desktop logged-in header shows only a hamburger icon and `Log Out`; Band 2 `"Add to event"` confirmation renders off-screen above Band 1; `.hero-badge` looks like an interactive status widget but is static.
- **Riley (Stress Tester):** Logged-in `provider`/`admin` sees guest acquisition copy on `public/index.php`; footer `#categories`/`#how-it-works` links are dead when logged in; sticky `.logged-hero` CTA remains Tab-focusable behind `.logged-home-bands`.
- **Casey (Mobile User):** Guest `.nav-links` disappears at `<=900px` with no menu toggle; `.nav-buttons .btn` shrinks below 44×44pt at `<=600px`; listing images lack `loading="lazy"` and explicit dimensions.

## Minor Observations
- Listing cards reuse `categoryImageAlt($listing['category_name'])` (`public/index.php:245,466`), giving every card in the same category identical alt text instead of including `$listing['listing_name']`.
- Band 3's empty state (`"No invitations or open events right now."`, `public/index.php:300`) has no recovery link to browse or plan an event.
- `Fraunces` is loaded via Google Fonts (`public/index.php:118`) even though `Runtime` overrides it on H1/H2s.

## Questions to Consider
1. What if the logged-in homepage focused on one primary job—a calm "Your Next Celebration" hub—instead of mixing event CRUD, 8 service cards, and community RSVPs in one scroll?
2. What would the guest hero look like if `.hero-badge` carried real marketplace proof instead of generic tagline copy?
3. How much clearer would the visual hierarchy become if `Runtime` were reserved strictly for the Salo logo mark?
