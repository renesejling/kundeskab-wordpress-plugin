# Changelog

Alle mærkbare ændringer i Kundeskab Leads-pluginnet dokumenteres her.

## [1.1.0] - 2026-08-11

### Tilføjet
- Understøttelse af WPForms (`wpforms_process_complete`)
- Understøttelse af Fluent Forms (`fluentform/submission_inserted`)
- Understøttelse af Elementor Pro Forms (`elementor_pro/forms/new_record`)
- Understøttelse af Ninja Forms (`ninja_forms_after_submission`)
- Automatiske opdateringer i WP-admin via GitHub Releases (plugin-update-checker)

### Uændret
- Feltmapping foregår stadig i Kundeskab, ikke i pluginnet.
- HMAC-SHA256-signeret overførsel, retry-kø, ingen ændringer.

## [1.0.0] - 2026-08-01

### Tilføjet
- Første udgivelse.
- Understøttelse af Gravity Forms og Contact Form 7.
- HMAC-signeret klient med retry-kø via WP-cron.
- Indstillingsside under WP-admin → Indstillinger → Kundeskab Leads.
