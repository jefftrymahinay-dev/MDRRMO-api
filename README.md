# Tomas Oppus MDRRMO Emergency Reporting REST API (MAhinay).


PHP 8.3 + PostgreSQL/PostGIS REST API for the **Municipality of Tomas Oppus, Southern Leyte** MDRRMO Constituents Website and Command Center.

## Endpoints
- `GET /` — API health check & endpoint index
- `POST /api/incidents/create.php` — Submit emergency incident reports (multipart `FormData` with optional photo <= 5 MB or JSON)
- `GET /api/incidents/list.php` — Retrieve reported incidents for the Command Center
- `GET /api/incidents/view.php?id=<incident_id>` — Retrieve single incident details

## Render Setup
1. Connect GitHub repo (`jefftrymahinay-dev/MDRRMO-api`) with **Docker** runtime (Apache bound dynamically to `$PORT`).
2. Add Environment Variable `DATABASE_URL` = your full PostgreSQL URL (`postgresql://user:password@host/dbname`).
3. Ensure `sql/schema.sql` has been executed on PostgreSQL.
