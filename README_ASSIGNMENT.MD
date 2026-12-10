## Risico's
- Authenticatie van het platform kan op elk moment veranderen.
- - Hierbij loop je dan het risico dat ze het verbeterd hebben en dat we helemaal niet meer
- Layout  van het platform kan veranderen waardoor we specifieke elementen niet meer kunnen uitlezen
-

# Werkwijze
- Authenticate onderzoek laten door Claude Code om te achterhalen hoe we kunnen inloggen
- - Geen inloggegevens gedeelt met derden (bijv Claude)

# Productie / uitrol instructies
- Zorgen dat er een cron staat op de Laravel Scheduler
- - Crawler moet elke ochtend starten (10:00)
- - Queue worker met 1 proces en 0 retries

# Afwijkingen t.o.v. opdracht
- Veilingsprijs is niet weg te halen op de purchases pagina. Via playwright MCP onderzocht en de pagina's laten crawlen met regels wat hij wel en niet mag inzien. (Geen facturen en verkoopcontracten etc.)
- - Ik heb de keuze gemaakt om voor nu wel de inkoopprijs op te nemen
- Niet elke veiling wordt in valuta EURO
- - T.b.v. data normalisatie ervoor gekozen om alles om te rekenen vanuit bronvaluta naar euro's.
- - Onderzoek door Claude laten doen naar veelvoorkomende merken en afkortingen
- - - Zo kunnen we in de toekomst makkelijk nieuwe platformen importeren en alles normaliseren naar dezelfde invoerdata.
