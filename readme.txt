=== Kundeskab Leads ===
Contributors: renesejling
Tags: leads, crm, forms, gravity forms, contact form 7, wpforms, fluent forms, elementor
Requires at least: 5.8
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sender formularindsendelser fra dit WordPress-site direkte til Kundeskab som leads.

== Description ==

Kundeskab Leads sender formularindsendelser fra dit WordPress-site til din
Kundeskab-konto (https://kundeskab.app) som leads, uden mellemled.

Understøttede formularsystemer:

* Gravity Forms
* Contact Form 7
* WPForms
* Fluent Forms
* Elementor Pro Forms
* Ninja Forms

Feltmapping (hvilket formularfelt der bliver navn/e-mail/telefon osv.) foregår
i Kundeskab under Indstillinger → Lead-kilder, ikke i pluginnet. Det betyder
at du ikke skal opdatere pluginnet, hvis du ændrer en formular.

Overførslen er signeret med HMAC-SHA256 og tidsstemplet, så kun din egen
Kundeskab-konto kan læse dataen. Sender-forsøg der fejler (fx pga.
netværksfejl) lægges i en kø og prøves igen automatisk i op til en time.

== Installation ==

1. Upload og aktivér pluginnet (Plugins → Tilføj nyt → Upload plugin).
2. Log ind i Kundeskab og gå til Indstillinger → Lead-kilder → Ny kilde.
3. Kopiér Endpoint URL, Source ID og Secret fra Kundeskab.
4. Indsæt dem under WP-admin → Indstillinger → Kundeskab Leads.
5. Vælg eventuelt, hvilke formularer der skal sende leads. Som standard sender alle.
6. Klik "Test forbindelse" for at bekræfte at opsætningen virker.

== Changelog ==

= 1.3.0 =
* Vælg, hvilke formularer der sender leads til Kundeskab. Eksisterende installationer sender fortsat fra alle formularer, indtil du vælger andet.

= 1.2.1 =
* Indsendelser med ukendt IP-adresse, user-agent eller referer bliver ikke længere afvist af Kundeskab.

= 1.2.0 =
* Indsendelser som Gravity Forms, Ninja Forms, Fluent Forms eller Elementor Pro Forms selv har markeret som spam, sendes ikke længere til Kundeskab.
* Ny filter-hook `rsk_kundeskab_should_send` til egen filtreringslogik.

= 1.1.0 =
* Tilføjet understøttelse af WPForms, Fluent Forms, Elementor Pro Forms og Ninja Forms.
* Automatiske opdateringer via GitHub Releases.

= 1.0.0 =
* Første udgivelse. Understøtter Gravity Forms og Contact Form 7.
