# Dedicated PostgreSQL server

Use a private persistent PostgreSQL 16+ host with a standby, encrypted volumes, WAL archival, tested off-host restores, monitoring and a TLS certificate matching the database hostname. Restrict ingress to the application and release runner over private connectivity or approved static egress. Never expose an unrestricted public database port.

On a fresh cluster, use an authenticated administrator psql session. Execute `psql -X -v ON_ERROR_STOP=1 -d postgres -f deploy/postgres/create.sql` once. In interactive psql set separate generated passwords with `\password vale_migrate` and `\password vale_web` using SCRAM. Keep credentials only in the relevant secret managers. Run `psql -X -v ON_ERROR_STOP=1 -d valevoir -U vale_migrate -f deploy/postgres/permissions.sql` before migrations.

Use the web login only for DATABASE_URL, with sslmode=verify-full and a trusted CA. Inject the owner login only into the isolated plan/migrate runner via DATABASE_URL_UNPOOLED. Follow deploy/README.md. After migration revoke web access to public.migrations and review grants for each new table. Do not expose the database owner to web instances. Keep staging separate. Never load legacy card databases. Only store the encrypted checkout snapshots and supported order fields through Laravel.
