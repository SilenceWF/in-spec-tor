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

## Set it up

1. **Ask the ERP owner for a read-only account** that may `SELECT` from a view returning one row per
   document with the customer, carrier and site (a view keeps the table structure out of this app).
   Allow the app server (AppServer2) to reach the database port, e.g. 1433 for SQL Server.
2. **PHP driver on the server.** MySQL/MariaDB and PostgreSQL work out of the box
   (`php-mysql`, `php-pgsql`). SQL Server needs Microsoft's ODBC driver and the `sqlsrv` and
   `pdo_sqlsrv` PHP extensions (Microsoft documents the Ubuntu steps). Check with `php -m | grep -i sql`.
3. **`.env`:**
   ```
   ERP_ENABLED=true
   ERP_DRIVER=sqlsrv        # or mysql, mariadb, pgsql
   ERP_HOST=<the ERP database address>
   ERP_PORT=1433            # optional
   ERP_DATABASE=<database name>
   ERP_USERNAME=<read-only user>
   ERP_PASSWORD=<its password>
   # ERP_ENCODING=Windows-1253   # only if Greek text comes out garbled
   ```
4. **`storage/app/erp.yaml`:** copy `docs/erp.example.yaml` and edit the query and the `map`.
   Readable by the web user: `sudo chgrp www-data storage/app/erp.yaml && sudo chmod 640 storage/app/erp.yaml`.
5. `php artisan config:cache`, then test from the server:
   ```bash
   php artisan erp:test            # settings and mapping
   php artisan erp:test 94532      # one real lookup (use a real document number)
   ```

## How it behaves

* Typing a number (at least three characters) looks it up after a short pause. Fields the person has
  already typed are never overwritten; fields filled by an earlier number are replaced when the number
  changes.
* A site (or any choice) from the ERP is matched to the form's options; no match → left empty.
* Every lookup is written to the audit log (`erp.lookup` / `erp.lookup_failed`) with the document
  number and the field names, never the values. The record keeps which fields came from the ERP.
* Limits: 40 lookups per person per minute; numbers may contain letters, digits and `. _ / -` only.
* Errors are never shown with details to the person; the database error is in `storage/logs/laravel.log`.
