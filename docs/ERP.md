# Filling the form from the ERP

When the form has a **document number** field (`document_field` in the form definition), the app can
look that number up in the company's ERP database as soon as it is typed and fill in the other fields
(customer, carrier, site…). The person can still change everything by hand, and if the ERP cannot be
reached the form simply stays manual: nothing is ever blocked.

**Read-only.** The app only runs the one `SELECT` you give it, with the number as a bound parameter.
Use a database account that can read one view and nothing else.

## What stays where

| What | Where | In git? |
| --- | --- | --- |
| Host, database, user and password | `.env` on the server (`ERP_*`) | never |
| The query and the field ↔ column mapping | `storage/app/erp.yaml` on the server | never (see `docs/erp.example.yaml`) |

Put the credentials in `.env` yourself; never paste them into chat, tickets or the repository.

**One mapping, several forms.** `map` lists field keys; a form simply ignores the keys it does not have.
With `supplier: customer` the receiving form fills *Supplier* from the same account name that the loading form
shows as *Customer*. The vehicle dropdown of the receiving form (`incoming_vehicles`) has no ERP list on
purpose (suppliers' trucks are not in the ERP): plates typed once are offered to everyone afterwards.

## Set it up

1. **Ask the ERP owner for a read-only account** that may `SELECT` from a view returning one row per
   document with the customer (or supplier), carrier and site (a view keeps the table structure out of this app).
   Allow the app server (AppServer2) to reach the database port, e.g. 1433 for SQL Server.
2. **PHP driver on the server (Ubuntu).** For SQL Server the simplest is FreeTDS, straight from Ubuntu:
   `sudo apt install -y php-sybase freetds-bin`, then restart PHP-FPM (`sudo systemctl restart php*-fpm`) and
   check `php -m | grep -i dblib`. (Microsoft's own `sqlsrv`/`pdo_sqlsrv` also work with
   `ERP_DRIVER=sqlsrv`, but need their ODBC repository.) MySQL/MariaDB and PostgreSQL work out of the
   box (`php-mysql`, `php-pgsql`).
3. **`.env`** (quote a password that contains `#`, `$` or spaces, e.g. `ERP_PASSWORD="pa#ss"`):
   ```
   ERP_ENABLED=true
   ERP_DRIVER=dblib         # SQL Server via FreeTDS; or sqlsrv, mysql, mariadb, pgsql
   ERP_HOST=<the ERP database address>     # ERP_IP is accepted as well
   ERP_PORT=1433            # optional
   ERP_DATABASE=<database name>
   ERP_USERNAME=<read-only user>
   ERP_PASSWORD=<its password>
   # ERP_ENCODING=Windows-1253   # only if Greek text comes out garbled
   ```
4. **Look around from the server** (structure only; no password is typed in the shell):
   ```bash
   php artisan config:clear
   php artisan erp:discover      # connects, then lists columns, relations and read permission of the tables
   php artisan erp:peek ESFIDocumentTrade --columns=Col1,Col2 --where=Col1 --value=94532
   ```
   `erp:discover` without `ERP_DATABASE` lists the databases the user can see. `erp:peek` shows up to 60
   rows of the columns you name (names are checked against the database; the value is a bound
   parameter), so pick columns without personal data.
5. **`storage/app/erp.yaml`:** copy `docs/erp.example.yaml` and edit the query and the `map`.
   Readable by the web user: `sudo chgrp www-data storage/app/erp.yaml && sudo chmod 640 storage/app/erp.yaml`.
6. Rebuild the cached settings **as the web user** (a cache built by another user, or before the last `.env` edit, is
   what the site keeps using): `sudo -u www-data php artisan config:cache`. Then test from the server:
   ```bash
   php artisan erp:test            # settings and mapping
   php artisan erp:test 94532      # one real lookup (use a real document number)
   ```

## Dropdown lists (carriers, vehicles…)

A text field marked `suggest: carriers` shows a dropdown while you type: the values of the `carriers` list from
`erp.yaml` (a SELECT whose first column is the value), cached for 15 minutes, plus values people added.
Free text is always possible. With `suggest_new: true` (the vehicle field) the dropdown also offers
**Add «text» to the list**, which shares the new value with everyone; an admin can remove typos under
**Admin → Dropdown lists**. The inspection keeps the plain text. `php artisan erp:test` shows how many
values each list returned. After changing a list in `erp.yaml`, clear its cache so the dropdown refreshes at once:
`sudo -u www-data php artisan cache:forget erp:list:vehicles` (or wait 15 minutes).

## How it behaves

* Typing a number (at least three characters) looks it up after a short pause. Fields the person has
  already typed are never overwritten; fields filled by an earlier number are replaced when the number
  changes.
* A site (or any choice) from the ERP is matched to the form's options; no match → left empty.
* Every lookup is written to the audit log (`erp.lookup` / `erp.lookup_failed`) with the document
  number and the field names, never the values. The record keeps which fields came from the ERP.
* Limits: 40 lookups per person per minute; numbers may contain letters (Greek too), digits, spaces and `. _ / -`, e.g. `ΤΔΑ-Ν25-56217`.
* Errors are never shown with details to the person; the database error is in `storage/logs/laravel.log`.
