# Helios Foods demo pack

The public demo company pack for in-spec-tor: a bilingual (Greek / English) example with
branding for both themes, four departments, a small roster and the vehicle / container
loading inspection form.

**Everything here is fictional.** "Helios Foods S.A." and every person in `people.csv` are
invented for demonstration only. The `.example` email domain cannot receive mail.

## Install

```
php artisan pack:install packs/demo --validate-only   # check only
php artisan pack:install packs/demo                   # load it
php artisan demo:seed                                 # optional: sample inspections
```

## Demo logins

All accounts use the password `password` (needs `ENABLE_LOCAL_AUTH=true`).

| Role      | Email                           | Can                                              |
|-----------|---------------------------------|--------------------------------------------------|
| Admin     | admin@helios-foods.example      | everything                                       |
| Reviewer  | reviewer@helios-foods.example   | see every submission, read-only, exports         |
| Submitter | submitter@helios-foods.example  | create and edit own inspections, never delete    |
| Submitter | operator@helios-foods.example   | same, a second person                            |

Do not use these credentials outside a demo environment.
