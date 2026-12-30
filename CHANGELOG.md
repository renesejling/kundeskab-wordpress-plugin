# Changelog

Alle mærkbare ændringer i Kundeskab Leads-pluginnet dokumenteres her.

## [1.3.0] - 2026-12-30

### Tilføjet
- Du kan nu vælge, hvilke formularer der sender leads til Kundeskab, under Indstillinger → Kundeskab Leads. Pluginnet finder selv sitets formularer.
- Filter-hooken `rsk_kundeskab_should_send` får nu formularens id som femte parameter.

### Uændret
- Efter opdateringen sendes der stadig leads fra alle formularer, indtil du vælger andet.

## [1.2.1] - 2026-09-09

### Rettet
- En indsendelse med en ukendt IP-adresse, user-agent eller referer (kan forekomme med Elementor og Ninja Forms) blev afvist af Kundeskab i stedet for gemt som lead, fordi den tomme værdi blev sendt som `null` i stedet for at blive udeladt.

## [1.2.0] - 2026-09-05

### Rettet
- Indsendelser som Gravity Forms, Ninja Forms, Fluent Forms eller Elementor Pro Forms selv har markeret som spam (Akismet, honeypot, reCAPTCHA m.fl.), sendes ikke længere videre til Kundeskab. Tidligere kørte flere af formular-hookene også for spam-markerede indsendelser, så spam kunne ende som et lead i Kundeskab selvom det aldrig nåede formularsystemets egen indbakke.

### Tilføjet
- Ny filter-hook `rsk_kundeskab_should_send($should_send, $provider, $external_id, $fields)` så et site kan tilføje egen filtreringslogik uden at ændre pluginnet.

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
