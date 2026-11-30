# Ontwerp van SpeedyPackage

De klant kan zich registreren, het e-mailadres bevestigen en tweestapsverificatie instellen. Daarna kan de klant een pakket aanmelden en verzonden en ontvangen zendingen volgen.

## Pakket aanmelden

De klant zoekt beide adressen op via PDOK en kiest het juiste resultaat. Laravel bewaart de bevestigde adressen en de pakketgegevens. Bij aanmelding krijgt het pakket een Track & Trace-code en ontvangt de geadresseerde een e-mail.

## Pakket volgen

De afzender en de ontvanger met het geverifieerde e-mailadres kunnen de tijdlijn bekijken. De tijdlijn leest de opgeslagen pakketstatussen uit de database.

## Database

[01_schema.sql](../database/sql/01_schema.sql) bevat het basisschema voor MySQL en MariaDB. [02_testdata.sql](../database/sql/02_testdata.sql) bevat oefengegevens.
