# in-spec-tor

A mobile-first inspection tool for logistics teams. Employees fill in a checklist (the demo pack has two forms: the
**vehicle / container loading inspection** `Ε13-1` and the **goods receiving inspection** `Ε41-7`) on their phone, reviewers check every submission, and
IT administrators control the platform. Sign-in is Microsoft Entra ID (Microsoft 365). Everything that
is specific to a company lives in a **company pack**; this repository is generic.

Greek: [README.el.md](README.el.md) · Licence: [Apache-2.0](LICENSE)

## Who can do what

| | Submitter | Reviewer | Administrator |
| --- | :---: | :---: | :---: |
| Fill in a new inspection (with photos and signature) | ✓ | ✗ | ✓ |
| See inspections | their own | all submitted | all (and deleted) |
| Edit an inspection | their own, until a reviewer opens it or an administrator locks it | ✗ | ✓ |
| Delete | ✗ | ✗ | ✓ (soft delete, restorable) |
| Lock / unlock | ✗ | ✗ | ✓ |
| Record / void a finding (a mistake found afterwards) | ✗ | ✗ | ✓ |
| See findings | on their own inspections (not voided ones) | all | all |
| Checker statistics (monthly, Excel) | ✗ | ✓ | ✓ |
| Excel (list) and PDF (record) | PDF of their own | ✓ | ✓ |
| Users, forms, departments, settings, Entra sync, audit log | ✗ | ✗ | ✓ |

- **Reviewers are strictly read-only.** The server refuses every write for them. Opening an
  inspection **locks it automatically** (the inspector can no longer edit what the reviewer saw; an
  administrator can unlock it, and the next reviewer visit locks it again). Both the view and the
  lock are in the audit log.
- **Every edit is kept.** Each save after the first submit is stored as a numbered revision that
  cannot be changed or deleted (enforced by database triggers), and every action is in a
  hash-chained audit log (`php artisan audit:verify`).
- **A deviation** (any **No** answer) forces the deviations text, flags the inspection in lists,
  filters, the dashboard and exports, and is enforced on the server.

## Findings and checker statistics

When a mistake is found after an inspection (all was confirmed, but the item was wrong), an administrator
opens the record and adds a **finding**: a category (managed in **Admin → Finding types**) and a comment.
The inspection is not changed; it is locked, so it stays as the inspector signed it. A finding entered by
mistake is voided with a reason, never deleted. **Statistics** shows, per inspector and month (by
inspection date), how many inspections they made, in how many something was found, and the share without
a finding, with Excel export. It counts only mistakes that were noticed and recorded. This is performance
data about employees: tell them it is kept before you use it.

## Faster inspections

- **One tap per section:** each checklist starts with *"is everything compliant?"*. **ΝΑΙ – all
  compliant** records every item at once; **ΟΧΙ** opens the items (preset to ΝΑΙ) for the exceptions.
  The record keeps whether a section was confirmed at once or item by item. A tampered request can
  never turn a **No** into a **Yes**.
- **Sections for different people:** the demo form splits *Vehicle & sealing* (items 1, 2, 11, done by
  the people who load) from *Load & pallets* (3 to 10). **Add another document to this vehicle**
  starts the next inspection with the vehicle details and vehicle checks already in (marked as
  carried over).
- **Document number** (παραστατικό) typed as three parts in one row (prefix · site code · number, e.g. ΤΔΑ-Ν25-56217), shown big beside the reference in the form, lists, detail page and PDF. The sites and their codes are managed in **Admin → Sites**.
- **Saved signature:** draw or upload it once under **My signature** and sign with one tap; every
  record keeps its own copy and says it was signed with the saved signature.
- **ERP lookup (optional, read-only):** type the document number and the customer, carrier and site
  fill in from the ERP. See [docs/ERP.md](docs/ERP.md).

## Made for phones

Bottom tab bar, one step per screen with a progress bar, 48 px **ΝΑΙ / ΟΧΙ / Δ/Ε** buttons, native
date pickers, camera capture with on-device photo shrinking, a finger signature pad, automatic draft
saving (with a local backup for poor warehouse Wi-Fi), a warning before leaving unsaved work, safe-area
support and an installable PWA (the app never caches inspection data).

## Quick start

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
php artisan pack:install packs/demo && php artisan demo:seed
npm run build && php artisan serve
```

Open <http://localhost:8000>. The demo pack (a fictional company) has these accounts, password
`password` (needs `ENABLE_LOCAL_AUTH=true`):

| Role | Email |
| --- | --- |
| Administrator | `admin@helios-foods.example` |
| Reviewer | `reviewer@helios-foods.example` |
| Submitter | `submitter@helios-foods.example` |

Never use these outside a demo.

## Production

1. Create a company pack from `packs/_skeleton` (see [docs/PACK_GUIDE.md](docs/PACK_GUIDE.md)) and keep it private.
2. Register an app in Microsoft Entra ID, redirect URI `<APP_URL>/auth/microsoft/callback`, and set
   `MICROSOFT_CLIENT_ID`, `MICROSOFT_CLIENT_SECRET` and `MICROSOFT_TENANT_ID`. Then set
   `ENABLE_LOCAL_AUTH=false`.
3. Serve over HTTPS and set `APP_URL`, `FORCE_HTTPS=true`, `SESSION_SECURE_COOKIE=true`. Mobile cameras
   and the PWA need HTTPS.
4. Run with Docker (`docker compose up -d`, see `docker-compose.yml`) or on Windows Server
   ([docs/HOSTING_WINDOWS.md](docs/HOSTING_WINDOWS.md)). The scheduler runs the nightly Entra directory sync.
5. Only people in the roster (pack, **Admin → Users**, Excel import or Entra approval) can sign in.

Mail (optional) is sent through Microsoft Graph; see **Admin → Settings**.

## Development

```bash
vendor/bin/pint        # code style
php artisan test       # tests
```

See [CONTRIBUTING.md](CONTRIBUTING.md) and [SECURITY.md](SECURITY.md).
