## Risico's
- De authenticatie van het platform kan op elk moment veranderen.
- - Daarbij lopen we het risico dat het platform de toegang heeft verbeterd of afgesloten, waardoor we er vanaf dat moment helemaal niet meer op kunnen.
- De layout/markup van het platform kan veranderen, waardoor we specifieke elementen niet meer kunnen uitlezen. Dan moeten we direct schakelen.

# Werkwijze
- Claude Code laten onderzoeken hoe de authenticatie werkt, om te achterhalen hoe we kunnen inloggen.
- - Geen inloggegevens gedeeld met derden (bijv. Claude).

# Productie- / uitrolinstructies
- Zorgen dat er een cron draait voor de Laravel Scheduler.
- - Een queue worker met 1 proces en 1 retry. Jobs lopen.

# Afwijkingen/verbeteringen t.o.v. de opdracht
- De startprijs van de veiling is niet op te halen op de Purchases-pagina. Dit heb ik onderzocht via de Playwright MCP en de pagina's laten crawlen met regels over wat hij wel en niet mag inzien (geen facturen, verkoopcontracten etc., alleen de Purchases-pagina).
- - Ik heb ervoor gekozen om voor nu wel de inkoopprijs op te nemen.
- Niet elke veiling wordt in euro's afgerekend.
- - Ten behoeve van datanormalisatie heb ik ervoor gekozen om alles vanuit de bronvaluta om te rekenen naar euro's.
- - Claude laten onderzoeken welke merken en afkortingen veel voorkomen.
- - - Zo kunnen we in de toekomst makkelijk nieuwe platformen importeren en alles normaliseren naar dezelfde invoerdata.
- - - Committen en pushen naar de feature branch is niet mogelijk: 403 unauthorized.
- Random Delay van dispatchen van de jobs om eventuele WAF zoals Cloudflare te omzeilen. (Wou Claude niet aan meer werken overigens)
- - Willekeurige minuut beginnend vanaf 1 tot 3 min met een willekeurig seconden
