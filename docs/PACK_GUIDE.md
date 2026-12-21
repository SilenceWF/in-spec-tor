# Company pack guide

A **company pack** is a folder that makes the platform yours: name, logo, colours for the light
and dark theme, departments, people and inspection forms. The engine in this repository stays generic; everything
company-specific lives in the pack.

```
packs/my-company/
├── pack.yaml          required: company, languages, branding
├── departments.yaml   optional: teams
├── people.csv         optional: roster
├── forms/             optional: inspection forms (one YAML each)
└── branding/
    ├── logo.svg       optional
    └── favicon.ico    optional
```

Start from `packs/_skeleton` (minimal) or `packs/demo` (a complete fictional example).

```bash
php artisan pack:install packs/my-company --validate-only   # lists every problem, changes nothing
php artisan pack:install packs/my-company                   # installs or updates
```

You can also zip the folder and upload it on the first-run setup screen or in
**Admin → Settings → Company pack**. Installing again **updates** what is there (matched by
department key, person email and form key); submitted inspections are never touched.

> Keep real packs private. `packs/*` is git-ignored in this repository, apart from `_skeleton` and `demo`.

## Translatable text

Any text shown to people can be a plain string (in `default_locale`) or a map per language:

```yaml
name: { el: "Ποιότητα", en: "Quality" }
```

## pack.yaml

| Key | Required | Meaning |
| --- | --- | --- |
| `format` | | Always `1` for now. |
| `slug` | ✓ | Short id: lowercase letters, digits, `-`, `_`. |
| `version` | | Your own version label, shown in Admin → Settings. |
| `company.name` | ✓ | Short name (header, emails, page titles). |
| `company.legal_name` | | Footer and PDFs. |
| `company.frameworks` | | Optional reference line in the footer, e.g. "Audit trail per ISO/IEC 27001:2022". |
| `company.contact_email` | | Who people contact for help. |
| `locales` | ✓ | Interface languages offered, e.g. `[el, en]`. |
| `default_locale` | | Defaults to the first of `locales`. |
| `timezone` | | Defaults to `Europe/Athens`. Times are stored in UTC. |
| `branding.logo` | | Path inside the pack (SVG preferred, or PNG). Shown on the dark header band. |
| `branding.favicon` | | ICO, PNG or SVG. Defaults to the logo. |
| `branding.font` | | `commissioner` (default, includes Greek) or `manrope` (Latin only; Greek falls back to Commissioner). |
| `branding.colors.light.*` / `branding.colors.dark.*` | | See below. |

### Colours

Each theme takes any of these keys (6-digit hex). Anything left out keeps the built-in palette
(apricot accent on a deep fig header).

| Key | Used for |
| --- | --- |
| `primary` | Accent: main buttons, active tab underline, today marker. |
| `primary_dark` | Hover / pressed accent. |
| `on_primary` | Text on top of the accent. Check the contrast. |
| `header` | The top band and dark buttons. |
| `canvas` | Page background. |
| `surface` | Cards and panels. |

```yaml
branding:
  colors:
    light: { primary: "#0F766E", primary_dark: "#115E59", on_primary: "#FFFFFF", header: "#0B1F3A" }
    dark:  { primary: "#2DD4BF", primary_dark: "#5EEAD4", on_primary: "#042F2E", header: "#0F2A4D" }
```

A flat list (`colors: { primary: … }`) is read as the light theme.

## departments.yaml

A list of sites or teams. They group people and appear in reports.

| Key | Required | Meaning |
| --- | --- | --- |
| `key` | ✓ | Short Latin id (`rnd`, `quality`). Used in `people.csv`; never change it once in use. |
| `name` | ✓ | Display name (translatable). |
| `color` | | Badge colour. |
| `notify_email` | | Optional shared mailbox (e.g. a Microsoft 365 group) for the department. |

## people.csv

```csv
name,email,role,departments,job_title,password
Jane Doe,jane.doe@example.com,admin,it*;quality,IT Manager,
```

| Column | Meaning |
| --- | --- |
| `name` | Full name. |
| `email` | Work email. People sign in with Microsoft 365 using this address. |
| `role` | `submitter` (default), `reviewer` or `admin`. See the README for what each may do. |
| `departments` | Department keys separated by `;`. A trailing `*` marks the department lead. |
| `job_title` | Optional. |
| `password` | Optional, only for local sign-in (`ENABLE_LOCAL_AUTH=true`), e.g. for a first admin. Never put real passwords in a shared pack. Set only when the person has none yet. |

Re-installing adds departments to people but never removes any; manage removals in **Admin → Users**.

## Forms (forms/*.yaml)

A **form** is an inspection checklist people fill in on their phone. Each file defines one form;
`packs/demo/forms/loading-inspection.yaml` is a complete example (the vehicle / container loading
inspection). Forms can also be built and edited in the app under **Admin → Forms** (a visual
builder); a pack form is the starting point, and **publishing** creates a new version. Inspections
always keep the version they were filled in on.

```yaml
key: loading-inspection              # short id, lowercase letters, digits, - or _
name: { el: "Έλεγχος φόρτωσης", en: "Loading inspection" }
description: { el: "…", en: "…" }    # optional, shown under the title
numbering: "INS-{YYYY}-{####}"       # reference numbers; the counter restarts every year
color: "#0F766E"                     # optional accent
icon: truck                          # optional: Lucide icon of the form's tile on the home page
title_field: vehicle                 # field shown as the record title in lists
site_field: site                     # optional: choice/text field used for the site filter and dashboard
document_field: document             # optional: text field with the document number, shown big beside the reference
date_field: inspected_at             # optional: date or datetime field used as the inspection date
record:                              # optional, printed on the PDF
  code: "Ε13-1"                      # the controlled form's code: the PDF starts with "Ε13-1 | <title>"
  edition: "1_ 03/12/2026"           # …and the line "Έκδοση: 1_ 03/12/2026" under it
  title: { el: "…", en: "…" }
  footer: { el: "…", en: "…" }
steps:                               # one screen each on the phone
  - name: { el: "Στοιχεία", en: "Details" }
    fields:
      - { key: customer, type: text, label: { el: "Πελάτης", en: "Customer" }, required: true }
```

### Field types

| Type | What the person sees |
| --- | --- |
| `text`, `textarea`, `number`, `date`, `datetime` | The usual inputs. A new `datetime` starts at the current date and time. A `number` can carry a limit (`unit`, `max`, `flag_over`, below). |
| `choice`, `multi` | One / several options from `options` (`- { value: warehouse, label: { el: "Αποθήκη", en: "Warehouse" } }`). Six or fewer show as buttons. |
| `checklist` | A list of `items`, each answered **Yes / No / N/A** (ΝΑΙ / ΟΧΙ / Δ/Ε) with large touch buttons. Every item must be answered. |
| `photos` | Camera or gallery photos, shrunk on the phone before upload. Inspectors can add photos but not remove them; administrators can. |
| `signature` | A signature drawn with a finger. At most one per form. |
| `user` | The inspector, filled in automatically from the signed-in account. At most one per form. |
| `document` | The document (παραστατικό) number as **three parts in one row**: a prefix from `prefixes` (e.g. `[ΤΔΑ, ΔΑΠ, ΠΔΣ]`), the code of a site, and the number. It is stored whole (`ΤΔΑ-Ν25-56217`). `site_field` names the `site` field that the row fills in. At most one per form. |
| `site` | A site chosen from **Admin → Sites** (never from the form file). When a `document` field names it in `site_field`, it is not asked on its own: the site code in the document number is the answer. At most one per form. |
| `note` | Fixed text shown on the form (`label` is the text, `hint` the small print). Nothing is asked. |

Field options: `key` (lowercase, required), `label` (required), `hint`, `required`, `half` (half width on
wide screens), `when: { field: …, in: [...] }` or `not: [...]` (show only if an earlier choice field has
these values), `required_when_flagged: <checklist key>` (or `"*"` for any checklist), and:

* `large: true` (text): shown big, meant for the document number;
* `carry: true` (text, choice, number, multi, checklist): copied into the next document of the same
  vehicle by **Add another document to this vehicle**;
* `unit: "°C"`, `max: 6`, `flag_over: true` (number): a measurement with a limit. The limit is shown under
  the field ("limit max 6 °C") and printed on the PDF. With `flag_over` a value **above** the limit turns red
  and counts as a deviation, exactly like a **ΟΧΙ** in a checklist: the record is flagged, shows in the
  "with deviations" filter and a field with `required_when_flagged: "*"` becomes mandatory. The field itself
  stays optional unless `required: true` (for example when no dates are received);
* `confirm_all: false` (checklist): by default a checklist starts with one question, *"is everything
  compliant?"* (**ΝΑΙ – all compliant** / **ΟΧΙ – something is not**). One tap records every item as
  ΝΑΙ; **ΟΧΙ** opens the items, preset to ΝΑΙ, for the exceptions. Set `false` to ask item by item;
* checklist items may carry `n: 11`, the number printed on the paper form, so a section can hold
  items 1, 2 and 11 and another items 3 to 10.

**Several forms.** Every `forms/*.yaml` of a pack is a form with its own `key`, `numbering` (so its own
yearly counter), `record.code` / `record.edition` and home-page tile. The demo pack ships the loading inspection
(`Ε13-1`, document prefixes ΤΔΑ / ΔΑΠ / ΠΔΣ) and the goods receiving inspection (`Ε41-7`, prefix ΠΠΡ, a
`supplier` instead of a customer, a dates temperature limit and the 12 receiving checks, goods first and
the vehicle second). The inspections list gets a tab per form (reviewers and administrators also get *All*), the
Excel export follows the tab, and **New** asks which form when more than one is active. The edition printed
on a PDF is the one of the form version the record was filled on, so publishing a new edition never rewrites
older records.

A checklist per section (for example *Vehicle & sealing* for the people who load, *Load & pallets* for the
inspector) is simply two `checklist` fields in two steps; the demo form shows it. How each checklist
was answered (all at once, or item by item), where a section was carried over from, and whether the
signature was drawn or the saved one from the profile is kept with the record and shown to reviewers.

`required_when_flagged` makes a text field mandatory whenever any item of that checklist (with `"*"`: of any
checklist) is answered
**No**. It is checked on the server, not just on the phone. A submission with at least one **No** is
flagged as a *deviation* in lists, filters, the dashboard and exports.

### Sites

Sites live in **Admin → Sites** (name, code, active), not in the form. A pack can bring them in an optional
`sites.yaml` (`- { code: Α01, name: Αποθήκη }`); installing again adds missing sites and never overwrites a
name changed in Admin. Use a `site` field (with a `document` row that sets it) and point `site_field` at it.

Older forms made the site list a `choice` field: that still works.

Make the site list a `choice` field and point `site_field` at it. The chosen site is stored by its
name in the company's default language so lists and filters agree. To add a site later, edit the form
in **Admin → Forms** and publish.
