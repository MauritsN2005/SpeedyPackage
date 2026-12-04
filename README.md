# SpeedyPackage

Dit is mijn Laravel-project voor PRO09. Een afzender kan een pakket aanmelden, een verzendetiket maken en de zending volgen. Distributie scant het pakket en kiest het sorteervak en de koerier. De koerier ziet zijn bezorgstops en de wegafsluitingen in zijn rayon. In Beheer kan ik accounts, rollen en rayons regelen.

## Lokaal opstarten

Ik draai de website met Laravel 13 en PHP 8.4 via Herd. De gegevens staan in MySQL of MariaDB. In `.env` vul ik de databasegegevens in. Bij `APP_URL` zet ik het HTTPS-adres van de site. Laravel gebruikt dat adres ook in mails en voor de QR-code op het etiket.

Als Laravel op hetzelfde Docker-netwerk draait als de database, gebruik ik `DB_HOST=db`. Draait Laravel via Herd op Windows, dan vul ik het adres en de poort in die Docker op Windows beschikbaar maakt. Voor de cache gebruik ik de tabelnamen uit `.env.example`.

### Database klaarzetten

Ik importeer [01_schema.sql](database/sql/01_schema.sql) in phpMyAdmin als ik met een lege database begin. Voor een oefendatabase kan ik daarna [02_testdata.sql](database/sql/02_testdata.sql) importeren. Heeft de database het basisschema al, dan ga ik direct naar de uitbreidingen hieronder. Laravel houdt zelf bij welke daarvan al zijn uitgevoerd.

~~~powershell
php artisan migrate --path=database/migrations/2026_11_27_000001_extend_speedypackage_for_pve.php --no-interaction
php artisan migrate --path=database/migrations/2026_11_27_171205_create_user_role_grants_table.php --no-interaction
php artisan migrate --path=database/migrations/2026_12_02_110124_add_delivery_options_and_traffic_paths.php --no-interaction
php artisan migrate --path=database/migrations/2026_12_03_112910_add_ndw_planning_source.php --no-interaction
php artisan migrate --path=database/migrations/2026_12_03_210903_add_sender_company_to_parcels_table.php --no-interaction
npm run build
~~~

Oudere pakketten kunnen verder vanaf hun laatst opgeslagen hoofdstatus. Nieuwe pakketten kunnen alle twaalf bezorgstappen doorlopen. In Distributie staat **Pakket kan gefactureerd worden** als een bezorgd pakket klaarstaat voor de export.

## Inloggen en accounts

Een afzender of ontvanger kan zelf een klantaccount aanmaken. Na registratie bevestig ik het e-mailadres en voeg ik het account toe aan mijn authenticator. Het eerste beheeraccount maak ik via de terminal aan.

~~~powershell
php artisan speedypackage:beheerder beheer@example.test --naam="SpeedyPackage beheer"
~~~

Laravel vraagt tijdens dit commando om een wachtwoord. Het account bevestigt bij de eerste aanmelding ook het e-mailadres en stelt 2FA in.

## Mail en wegafsluitingen

Voor echte mail vul ik de SMTP-instellingen in bij de `MAIL_`-velden in `.env`. Met `MAIL_MAILER=log` kan ik lokaal testen en de links in de log terugvinden. Bij lokale ontwikkeling schrijft de app ook een kopie in `storage/logs/mail.log`.

De scheduler draait via `php artisan schedule:run` elke minuut. Hij probeert om de vijf minuten de actuele NDW-meldingen te halen en openstaande Track & Trace-mails te versturen. Als ik de actuele meldingen meteen wil bijwerken, gebruik ik `php artisan speedypackage:verkeer`.

Bij **Mijn route** kan de koerier zijn eigen stops zien en de afsluitingen filteren op rayon of wegen. De pagina heeft ook een knop voor NDW-planning.

## Facturatie

Voor het facturatiesysteem maak ik een eigen Sanctum-token aan.

~~~powershell
php artisan speedypackage:facturatietoken "Mijn facturatiesysteem"
~~~

1. Het facturatiesysteem vraagt een export aan via `POST /api/v1/facturatie/exports`. Het stuurt het Bearer-token mee en zet een eigen aanvraagsleutel in de header `Idempotency-Key`.
2. Moet het systeem dezelfde aanvraag opnieuw proberen, dan gebruikt het dezelfde sleutel. Het krijgt dan dezelfde export terug. Voor een volgende export maakt het een nieuwe sleutel.
3. Na het verwerken bevestigt het systeem de export via `POST /api/v1/facturatie/exports/{export_id}/bevestig`. Het geeft `factuurnummer` mee in de JSON. Daarna hebben deze pakketten de status **Gefactureerd**.

## Waar staat de code?

| Onderdeel | Waar ik kijk |
| --- | --- |
| Routes | [routes/web.php](routes/web.php) koppelt pagina's en formulieren aan controllers. [routes/api.php](routes/api.php) doet dat voor de facturatie. |
| Invoer en rechten | [Requests](app/Http/Requests) controleren formuliergegevens. [ParcelPolicy](app/Policies/ParcelPolicy.php) bepaalt wie een pakket mag bekijken, aanmaken of gebruiken. |
| Controllers, services en modellen | Een [controller](app/Http/Controllers) ontvangt een verzoek. De [services](app/Services) doen het werk, zoals een status opslaan. [Modellen](app/Models) koppelen de gegevens aan de database. |
| Schermen | [Blade](resources/views) maakt de schermen. De [CSS](resources/css/app.css) verzorgt de opmaak. [JavaScript](resources/js) regelt onder meer de adreszoeker en de scanner. |
| Instellingen en taal | In [config](config) staan onder meer de pakkettypes, mail en inloginstellingen. De Nederlandse meldingen staan in [lang](lang). |
| Database en tests | In [database](database) staan het schema, de uitbreidingen en de oefendata. In [tests](tests) staan de automatische controles. |

Bij **Pakket aanmelden** is die volgorde goed te zien. De route gaat naar `ParcelController`. `StoreParcelRequest` controleert het formulier. `ParcelRegistration` slaat via de modellen en database het pakket en de extra gegevens op. Daarna opent de controller de pakketpagina.

## Testen

~~~powershell
php artisan test --compact
npm run build
~~~

De automatische tests gebruiken SQLite in het geheugen. Voor koppelingen zoals PDOK en NDW geven de tests zelf oefenantwoorden terug. De belangrijkste scenario's staan ook in de [acceptatietest](docs/acceptatietest.md).
