# valrvoirlatestupdated

## Valevoir import
Source Ahsaan-ZAG/Valevoir at 6847f7f930fa9ee8ae1b9f68d5a64cf0a2e9362e. No payment gateway or card collection. New orders are unpaid. Do not import the source databases or environment.

Use PHP satisfying composer.lock, Composer 2 and Node 22. Install with `composer install` and `npm ci`. Provision fresh APP_KEY via a secure deployment environment and an independent random CUSTOMER_INDEX_KEY (at least 32 bytes). Use database sessions and cache, HTTPS, persistent media storage and a managed relational database. Configure the web root as public/. Never serve the repository root. Run `php artisan test`, `vendor/bin/pint --test`, `npm run build` and review `php artisan migrate --pretend` before `php artisan migrate --force`. Seed only a fresh database with temporary ADMIN_SEED_EMAIL and ADMIN_SEED_PASSWORD. Remove seed credentials afterwards.

Orders.shipping_address uses the existing JSON column with v=1 and Laravel authenticated ciphertext. Customer identity is separately encrypted. Email columns hold keyed lookup digests on new rows. Retain prior APP_KEY values via APP_PREVIOUS_KEYS while re-encrypting and validating old rows before retiring keys. Never change the lookup key without coordinated reindexing. Legacy plaintext data requires offline migration before enabling writes; avoid mixing formats. Proposed retention pending owner approval: review identity and address removal 90 days after fulfilment subject to returns and legal holds; retain minimal audit metadata 90 days. No automatic deletion.
