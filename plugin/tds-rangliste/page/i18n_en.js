// English version of the page. German is the source language: exact German strings are looked up in
// EN_TEXT; composed sentences use T('deutsch', 'english') in page.html. tests/test_site.py checks
// that every tooltip has an entry here.
const EN_TEXT = {
  'Standort': 'Location', 'Standortübersicht': 'Location overview', 'Letztes Event': 'Latest event',
  'Zu diesem Standort gibt es keine Ergebnisse.': 'There are no results for this location.',
  'Events an diesem Standort': 'Events at this location', 'Podium je Turnier': 'Podiums per tournament',
  'Fechter:innen an diesem Standort': 'Fencers at this location', '1. Platz': '1st place', '2. Platz': '2nd place', '3. Platz': '3rd place',
  'Köln': 'Cologne', 'Kopenhagen': 'Copenhagen', 'Pfalz': 'Palatinate',
  'Eventübersicht': 'Event overview', 'Übersichten': 'Overviews', 'Einzelturnierübersicht': 'Individual tournament overview', 'Teamturniere': 'Team tournaments', 'Ganzes Event': 'Whole event', 'Format': 'Format', 'Phase': 'Stage', 'Aufbau': 'Structure', 'Gänge vorgegeben': 'Exchanges set', 'Gänge gefochten': 'Exchanges fought', 'Erreicht': 'Reached', 'Pool': 'Pool', 'Pools': 'Pools', 'Poolplatz': 'Pool rank', 'Champions-Pool': 'Champions pool',
  'Platz innerhalb des Pools nach dem Ranking der Turniersoftware; gleiche Quoten teilen sich den Platz. Die Buchstaben ordnen die Pools nach ihrem besten Platz; in der Turniersoftware können sie anders heißen.':
    'Rank within the pool by the ranking of the tournament software; equal rates share the rank. The letters order the pools by their best rank; the tournament software may have named them differently.',
  'Stand': 'Standing', 'Zwischenplatz': 'Interim rank', 'Endplatz': 'Final place',
  'Reihenfolge nach dem Ranking der Turniersoftware; nach dem Champions-Pool stehen zuerst dessen Teilnehmende, dann alle anderen nach der Vorrunde. Die Werte fassen alle Gänge bis zu diesem Stand zusammen: Nach Unbeschadet % sortiert ergibt sich die Sicht der Liga-Wertung.':
    'Ordered by the ranking of the tournament software; after the champions pool its participants come first, then everyone else by the preliminary round. Values combine all exchanges up to this point: sorted by unharmed % you get the view of the league rating.',
  '„Qualifiziert, nicht weiter angetreten“: nach der Vorrunde weitergekommen, in der nächsten Runde aber nicht mehr gefochten; der nächste Rang ist nachgerückt. Im Endstand deshalb hinter allen, die die nächste Runde gefochten haben.':
    '“Qualified, did not continue”: advanced after the preliminary round but did not fence in the next one; the next rank moved up. In the final standing therefore behind everyone who fenced the next round.',
 
  'Vorgabe laut Einstellung in der Turniersoftware. Mehr Gänge sind Zusatzgänge, die je nach Siegkriterien und Zusatzregeln gefochten werden; Ergebnisse stehen wie gespeichert.': 'As set in the tournament software. More exchanges are extra exchanges, fought depending on the winning criteria and extra rules; results are shown as stored.',
  'Je Person: unbeschadete Gänge · Punkte, darunter die einzelnen Gänge (oben : unten). Fett: Sieg nach unbeschadeten Gängen, dann Punkten, dann 3-Punkte-Treffern.': 'Per person: unharmed exchanges · points, below the single exchanges (top : bottom). Bold: winner by unharmed exchanges, then points, then 3-pointers.',
  'Events': 'Events', 'Event': 'Event', 'Teilnehmende': 'Participants', 'Teams': 'Teams', 'Mitglieder': 'Members', 'Teams an diesem Standort': 'Teams at this location',
  'Zu diesem Event gibt es keine Ergebnisse.': 'There are no results for this event.',
  'Wertung über': 'Rated over', 'Turniere im Score': 'Tournaments in score', 'Je Rangliste': 'Per ranking',
  'Alle vier zusammen': 'All four combined', 'Alle vier Ranglisten': 'All four rankings', 'alle Turniere': 'all tournaments',
  'Unentschieden %': 'Draws %', 'Niederlagen %': 'Losses %',
  'Vereine': 'Clubs', 'Vereinsranking': 'Club ranking', 'Zusatzstatistik': 'extra statistic', 'Alle Jahre': 'All years', 'Beide': 'Both',
  'Reihenfolge nach Ø Unbeschadet %, bei Gleichstand Ø Punkte %, dann Siege %. Einen Platz gibt es, sobald in dieser Auswahl mindestens eines zutrifft: mehr als 1 Person, mehr als 1 Event oder mehr als 25 Gefechte. Gezählt wird jeweils, was für den Verein gefochten wurde; Doppelmeldungen zählen für beide, vereinsinterne Gefechte für beide Seiten. Kein Teil der Liga-Wertung.':
    'Ordered by Ø unharmed %, ties by Ø points %, then wins %. A club is ranked as soon as one of these applies in the selection: more than 1 person, more than 1 event or more than 25 fights. Counted is what was fenced for the club; double registrations count for both clubs, fights between club mates for both sides. Not part of the league rating.',
  'Fechter:innen': 'Fencers', 'Kommentar': 'Comment', 'doppelte Mitgliedschaft: ': 'dual membership: ', 'gewechselt zu ': 'moved to ',
  'Zu diesem Verein gibt es keine Ergebnisse.': 'There are no results for this club.',
  'Gezählt sind die Ergebnisse aller Events, bei denen jemand für diesen Verein gemeldet war (alle Jahre und Turniere). Doppelmeldungen zählen für beide Vereine. Vereinsinterne Gefechte zählen für beide Seiten.':
    'Counted are the results from all events at which someone was registered for this club (all years and tournaments). Double registrations count for both clubs. Fights between club mates count for both sides.',
  'Jahresrangliste': 'Annual Ranking', 'Namenssuche': 'Search by name', 'Jahr': 'Year', 'Rangliste': 'Ranking',
  'Ansicht': 'View', 'Auf- und Abstieg': 'Rank changes', 'Pfeile anzeigen': 'Show arrows', 'Spalten': 'Columns', 'Zusatzturniere': 'Extra tournaments', 'Zusatzturnier': 'Extra tournament',
  'Einfach': 'Simple', 'Erweitert': 'Advanced', 'Ewige Liste': 'All-time list', 'ungerankt': 'unranked',
  'Platz': 'Rank', 'Name': 'Name', 'Verein': 'Club', 'Score': 'Score', 'Gewertete Turniere': 'Counted tournaments',
  'Turnierplätze': 'Tournament places', 'Σ Punkte %': 'Σ Points %', 'Σ 3-Punkte %': 'Σ 3-pointers %',
  'Gefechte': 'Fights', 'S / U / N': 'W / D / L', 'Clean S / N / Doppel': 'Clean W / L / Double', 'Gänge': 'Exchanges', 'Ø Unbeschadet %': 'Ø Unharmed %',
  'Ø Punkte %': 'Ø Points %', 'Ø 3-Punkte %': 'Ø 3-pointers %', 'Karten': 'Cards', 'S': 'W', 'U': 'D', 'N': 'L', 'Doppel': 'Double', 'Clean ': 'Clean ',
  'Clean gewonnene Gänge': 'Clean won exchanges', 'Clean verlorene Gänge': 'Clean lost exchanges', 'Doppel-Gänge': 'Double exchanges',
  'Siege': 'Wins', 'Unentschieden': 'Draws', 'Niederlagen': 'Losses', 'Sieg': 'Win', 'Niederlage': 'Loss',
  'Turnier': 'Tournament', 'Turniere': 'Tournaments', 'Datum': 'Date', 'Turnierplatz': 'Tournament place', 'Unbeschadet %': 'Unharmed %',
  'Punkte %': 'Points %', '3-Punkte %': '3-pointers %', 'Disziplin': 'Discipline', 'Im Jahres-Score': 'In yearly score',
  'Platz im Jahr': 'Rank in year', 'zählt': 'counts', 'nicht unter den besten 3': 'not in the best 3',
  'nicht unter den besten 5': 'not in the best 5', 'unter 4 Gefechten – zählt nicht': 'fewer than 4 fights – does not count',
  'Kein Name gefunden.': 'No name found.', 'zum Profil': 'open profile', '← Zur Rangliste': '← Back to ranking',
  'Zu diesem Namen gibt es kein Profil.': 'There is no profile for this name.',
  'Siege %': 'Wins %', 'Punkte : Gegenpunkte': 'Points : points against',
  'Gänge mit Gegentreffer %': 'Exchanges with a hit received %', 'Beide gepunktet %': 'Both scored %',
  'Turniersiege': 'Tournament wins', 'Podestplätze 1. / 2. / 3.': 'Podiums 1st / 2nd / 3rd',
  'Verschiedene Gegner:innen': 'Different opponents', 'Nach Disziplin': 'By discipline',
  'Nach Turnier': 'By tournament', 'Pool und Finalrunden': 'Pools and elimination rounds',
  'Phase (laut Turniersoftware)': 'Stage (as set up in the software)', 'Poolrunden': 'Pool rounds',
  'K.-o.- und Finalrunden': 'Elimination rounds and finals', 'Verteilung der eigenen Punkte je Gang': 'Own points per exchange',
  'Eigene Punkte': 'Own points', 'Anteil %': 'Share %', 'Turnierplatzierungen': 'Tournament placings',
  'Platzierungen in den Jahresranglisten': 'Places in the annual rankings',
  'Bestes Turnier je Disziplin (ab 4 Gefechten, nach Unbeschadet %)': 'Best tournament per discipline (4+ fights, by unharmed %)',
  'Verlauf nach Event und Jahr': 'Timeline by event and year', 'Vereinshistorie': 'Club history',
  'Gegnerbilanz': 'Record against opponents', 'Gegner:in': 'Opponent', 'Gegenpunkte': 'Points against',
  'Alle Turnierergebnisse': 'All tournament results', 'Gänge als eigene Punkte : Gegenpunkte.': 'Exchanges as own points : opponent points.',
  'Runde': 'Round', 'Ergebnis': 'Result', 'Kennzahl': 'Metric', 'Werte als Tabelle': 'Values as a table',
  'Impressum': 'Legal notice', 'Datenschutz': 'Privacy', 'Seitschwert': 'Sidesword',
};

const EN_TIPS = {
  tips: {
    clean: 'Exchanges of the year in this ranking by stored points: clean W = only own side scored, clean L = own side did not score (including 0:0), double = both scored (double hit or afterblow). No effect on the score.',
    tp: 'Place in every tournament of the year in this ranking, in date order. Sorting uses the best place. No effect on the score.',
    platz: 'Order by score. Tie-breaks: Σ points %, then Σ 3-pointers %. If everything is equal, the rank is shared.',
    score: 'Sum of the unharmed % of the best 3 tournaments with at least 4 fights (e.g. 87 + 43 + 32 = 162).',
    gew: 'Tournaments that enter the score (at most 3), out of all of the person\'s tournaments in this year and ranking.',
    sp: 'Sum of points % over the same tournaments as the score. Points % = own points ÷ (3 × exchanges). First tie-break.',
    sh: 'Sum of 3-pointers % over the same tournaments as the score. 3-pointers % = exchanges with exactly 3 own points ÷ exchanges. Second tie-break.',
    gefechte: 'All fights (pairings) of the year in this ranking.',
    sun: 'W, D and L in the column header sort separately. Fights: wins / draws / losses. A fight is decided by more unharmed exchanges, then more points, then more 3-pointers. No effect on the score.',
    gaenge: 'All exchanges (bouts) of the year in this ranking.',
    au: 'Exchanges in which the opponent scored 0 ÷ all exchanges of the year (all tournaments). No effect on the score.',
    ap: 'Own points ÷ (3 × all exchanges of the year), over all tournaments. No effect on the score.',
    ah: 'Exchanges with exactly 3 own points ÷ all exchanges of the year, over all tournaments. No effect on the score.',
    karten: 'Yellow, red and black cards, counted per event across all its tournaments. No effect on the rating.',
  },
  ewig: {
    clean: 'Exchanges from all years in this ranking by stored points: clean W = only own side scored, clean L = own side did not score (including 0:0), double = both scored (double hit or afterblow).',
    platz: 'Order by the all-time score. Tie-breaks: Σ points %, then Σ 3-pointers %. If everything is equal, the rank is shared.',
    score: 'Sum of the unharmed % of the best tournaments from all years with at least 4 fights. How many count can be set above the table (default: 5).',
    gew: 'Tournaments that enter the score, out of all tournament results in this selection.',
    tp: 'Place in every tournament of this ranking, in date order. Sorting uses the best place.',
    gefechte: 'All fights (pairings) from all years in this ranking.',
    gaenge: 'All exchanges (bouts) from all years in this ranking.',
    au: 'Exchanges in which the opponent scored 0 ÷ all exchanges from all years. No effect on the score.',
    ap: 'Own points ÷ (3 × all exchanges from all years). No effect on the score.',
    ah: 'Exchanges with exactly 3 own points ÷ all exchanges from all years. No effect on the score.',
  },
  profile: {
    'Clean S / N / Doppel': 'Single exchanges by stored points: clean W = only own side scored, clean L = own side did not score (including 0:0), double = both scored (double hit or afterblow).',
    'Teilnehmende': 'Number of different people. Teams are not counted.',
    'Unentschieden %': 'Drawn fights ÷ all fights of the club. This makes large and small clubs comparable.',
    'Niederlagen %': 'Fights lost ÷ all fights of the club. Wins %, draws % and losses % add up to 100 % (apart from rounding).',
    'Verein': 'Club for which the counted results were fenced.',
    'Podestplätze 1. / 2. / 3.': 'Number of 1st, 2nd and 3rd tournament places. Sorting looks at 1st places first.',
    'Fechter:innen': 'Everyone who was registered for this club at one event or more. Anonymous fencers are not included.',
    'Kommentar': '“Dual membership”: registered for both clubs at once, or listed as dual. “Moved to”: registered only for another club at the latest event. Derived from event registrations, not a membership list.',
    'Events': 'Number of events at which the person fenced in at least one tournament.',
    'Gefechte': 'Number of fights (pairings). A fight consists of several exchanges (bouts) against the same opponent, typically 3 to 5, sometimes more depending on the event format and extra rules.',
    'S / U / N': 'Wins / draws / losses by fights. A fight is decided by more unharmed exchanges, then more points, then more 3-pointers.',
    'Siege %': 'Fights won ÷ all fights. Draws do not count as wins.',
    'Gänge': 'Number of exchanges (bouts).',
    'Ø Unbeschadet %': 'Exchanges in which the opponent scored 0 ÷ all exchanges (survival percentage).',
    'Ø Punkte %': 'Own points ÷ (3 × all exchanges).',
    'Ø 3-Punkte %': 'Exchanges with exactly 3 own points ÷ all exchanges.',
    'Punkte : Gegenpunkte': 'Total own points and total points the opponents scored in these exchanges.',
    'Gänge mit Gegentreffer %': 'Exchanges in which the opponent scored ÷ all exchanges (from 30 Nov 2026 also 0:0 exchanges). Together with unharmed % this makes 100 %.',
    'Beide gepunktet %': 'Exchanges in which both sides scored ÷ all exchanges.',
    'Turniersiege': 'How often the person took 1st place in a tournament.',
    'Verschiedene Gegner:innen': 'Number of different people fenced. Anonymous fencers are not counted.',
    'Karten': 'Yellow, red and black cards. The software counts them per event across all its tournaments. No effect on the rating.',
    'Nach Disziplin': 'All values split into sidesword and rapier, each including Women+ and extra tournaments.',
    'Nach Turnier': 'All values per kind of tournament (e.g. Sidesword Open) over all years.',
    'Pool und Finalrunden': 'Split by round type in the tournament software. A champions or final pool set up separately in the software counts as a pool round of the same tournament.',
    'Verteilung der eigenen Punkte je Gang': 'In how many exchanges the person scored 0, 1, 2 or 3 points.',
    'Turnierplatzierungen': 'Final place per tournament: final, 3rd place match and elimination rounds first, otherwise the highest stage reached and its ranking. Calculated from the stored results.',
    'Platzierungen in den Jahresranglisten': 'Rank and score in the annual ranking per kind of tournament. Score = sum of unharmed % of the best 3 tournaments with at least 4 fights.',
    'Bestes Turnier je Disziplin (ab 4 Gefechten, nach Unbeschadet %)': 'The tournament with the highest unharmed rate per discipline. Ties are decided by the points rate.',
    'Verlauf nach Event und Jahr': 'One point per event and discipline, all tournaments of a discipline combined, in date order. Events are evenly spaced. Tournaments with fewer than 4 fights are shown too.',
    'Vereinshistorie': 'Club the person was registered for at each event.',
    'Gegnerbilanz': 'Record against each person over all years and tournaments, from this profile\'s point of view. Sorted by number of fights.',
    'Alle Turnierergebnisse': 'One row per event and tournament with all rates, places and whether the tournament counted towards the yearly score.',
    'Eigene Punkte': 'Own points (per exchange, or the total against this opponent).',
    'Anteil %': 'Share of these exchanges among all exchanges.',
    'Gegenpunkte': 'Total points this opponent scored against the fencer.',
    'Turnierplatz': 'Final place in this tournament and size of the field.',
    'Platz': 'Rank in the annual ranking. “(unranked)”: extra tournament outside the league rating.',
    'Score': 'Sum of unharmed % of the best 3 tournaments of the year.',
    'Gewertete Turniere': 'Tournaments in the score, out of all of the person\'s tournaments in this year and ranking.',
    'Unbeschadet %': 'Exchanges in which the opponent scored 0 ÷ all exchanges in this tournament.',
    'Punkte %': 'Own points ÷ (3 × exchanges in this tournament).',
    '3-Punkte %': 'Exchanges with exactly 3 own points ÷ exchanges in this tournament.',
    'Runde': 'Round name as stored in the tournament software.',
    'Ergebnis': 'Outcome of the fight: more unharmed exchanges, then more points, then more 3-pointers.',
  },
  detail: {
    'Clean S / N / Doppel': 'Exchanges in this tournament: only own side scored / own side did not score (including 0:0) / both scored (double hit or afterblow).',
    'Im Jahres-Score': 'Whether the tournament is among the best 3 that form the score of that year.',
    'Platz im Jahr': 'Rank in the annual ranking of this kind of tournament.',
    'Turnierplatz': 'Final place in this tournament: final, 3rd place match and elimination rounds first, otherwise the highest stage reached and its ranking.',
    'Unbeschadet %': 'Exchanges in this tournament in which the opponent scored 0 ÷ all exchanges in this tournament.',
    'Punkte %': 'Own points ÷ (3 × exchanges in this tournament).',
    '3-Punkte %': 'Exchanges with exactly 3 own points ÷ exchanges in this tournament.',
    'Gefechte': 'Fights (pairings) in this tournament. The tournament counts from 4 fights.',
    'S / U / N': 'Fights: wins / draws / losses.',
    'Gänge': 'Exchanges (bouts) in this tournament.',
    'Verein': 'Club the person was registered for at this event.',
    'Karten': 'Cards of the person at this event, across all tournaments.',
  },
};

const EN_HTML = {
  report: `Found a mistake? Please report it to
    <a href="mailto:events@schildwache-potsdam.de?subject=TdS%20ranking%3A%20error">events@schildwache-potsdam.de</a>.`,
  explain: `
    <h3>How the rating works</h3>
    <p><b>Terms:</b> an <b>event</b> is one occasion at one location and date (1 to 3 days). An event consists of
      <b>tournaments</b>, e.g. Sidesword Open or Sidesword Women+. The <b>discipline</b> is the weapon (sidesword, rapier),
      the <b>category</b> is Open or Women+. Qualifiers or pools, the champions round and elimination rounds belong to one
      tournament, even if the tournament software keeps them apart. A <b>fight</b> is a pairing of two fencers (or teams);
      it consists of several <b>exchanges</b> (bouts), typically 3 to 5, sometimes more depending on the event format and extra rules.</p>
    <p><b>Every exchange of every fight</b> counts: pools, qualifiers, champions round, elimination rounds,
      finals and extra exchanges. Winning or losing the fight does not matter. For each person and tournament there are three rates over all exchanges:</p>
    <ul>
      <li><b>Unharmed %</b> (survival percentage): exchanges in which the opponent scored 0, divided by all exchanges.
        As in the tournament software, a 0:0 exchange counts as unharmed for both; at events from 30 Nov 2026 on it counts as lost for both.</li>
      <li><b>Points %</b>: own points divided by the maximum possible points (3 per exchange).</li>
      <li><b>3-pointers %</b>: exchanges with exactly 3 own points, divided by all exchanges.</li>
    </ul>
    <p>A tournament only counts from <b>4 fights</b>. The <b>score</b> is the sum of the unharmed rates of the
      <b>best 3 tournaments</b> of a year in that ranking (e.g. 87 + 43 + 32 = 162). Ties are broken by the sum of the points rates, then the sum of
      the 3-pointer rates of the same tournaments; after that the rank is shared. With fewer than 3 tournaments, the available ones are added up.</p>
    <p>The table also shows the <b>averages (Ø)</b> over all exchanges of the year in that ranking, including tournaments with
      fewer than 4 fights or outside the best 3, and the fight record <b>W / D / L</b>. A fight is won by whoever has more
      unharmed exchanges in it, then more points, then more 3-pointers, as in the tournament software. Neither affects the score.</p>
    <p>Tables show the <b>current club</b> (from the most recent event). Expanded rows show the club history: the club the
      person was registered for at each event.</p>
    <p>The <b>ⓘ</b> next to a column header explains how a value is composed (tap or click). Clicking a name opens the
      <b>fencer profile</b> with all statistics, clicking a club the <b>club overview</b>.</p>
    <p>The <b>tournament place</b> applies per tournament: the final decides places 1 and 2, the 3rd place match places
      3 and 4; fencers eliminated in an earlier round share the place. Everyone else is ordered by the highest stage reached
      and the software's ranking of that stage. It is calculated from the stored results and does not affect the score.</p>
    <p>The <b>all-time list</b> combines all years. Its score is the sum of the unharmed rates of the <b>best 5 tournaments</b>;
      otherwise the same rules apply. All columns can be sorted. As an extra view you can change the number of counted tournaments or
      rate over all four rankings at once; each tournament result then counts on its own (without extra tournaments).</p>
    <p><b>Event and tournament pages</b> show per tournament the format, the exchanges set and fought, the elimination bracket,
      the pools with the rank in each pool and, under “Standing”, the standing after the preliminary round and the champions pool.
      The colours mark the highest stage reached. <b>W / D / L</b> counts fights, <b>Clean W / L / Double</b> single exchanges
      (only own side scored / own side did not score / both scored). Teams do not count as participants, but their fights and exchanges do.</p>
    <p><b>Clubs:</b> once a new club is registered for a person, that registration applies from then on, even if a later one
      shows the old state again. Earlier events stay with the club registered at the time.</p>
    <p>The categories Open and Women+ are ranked separately. Cards (yellow, red, black) are shown but do not count; the software counts
      them per person for the whole event, across all tournaments. Extra tournaments are calculated in the same way; their places
      are marked <b>(unranked)</b> because they are not part of the league rating. Results are taken over as stored in the
      tournament software. Values are shown with one decimal place and calculated exactly.</p>`,
  impressum: `
      <summary>Legal notice</summary>
      <p><b>Schildwache Potsdam e.V.</b><br>c/o Stephan Eickelmann<br>Geschwister-Scholl-Str. 92<br>14471 Potsdam, Germany</p>
      <p>E-mail: <a href="mailto:events@schildwache-potsdam.de">events@schildwache-potsdam.de</a></p>
      <p>Represented by the chairpersons Martin Höppner (sport &amp; education) and Dr. Stephan Eickelmann
        (organisation &amp; finances), each authorised to represent the club alone.</p>
      <p>Register entry: Amtsgericht Potsdam (local court), VR 9530 P</p>
      <p>Responsible for content: Dr. Stephan Eickelmann, address as above.</p>
      <p>The rankings are calculated from the stored tournament data to the best of our knowledge. Please report mistakes to
        <a href="mailto:events@schildwache-potsdam.de">events@schildwache-potsdam.de</a>. Full legal notice (German, authoritative):
        <a href="https://schildwache-potsdam.de/impressum">schildwache-potsdam.de/impressum</a></p>`,
  datenschutz: `
      <summary>Privacy</summary>
      <p>This page is a static file. It sets no cookies, uses no analytics or tracking services and loads no content from
        third parties; fonts and logos are included. Your view and language settings are stored only in your own browser.</p>
      <p>It shows name, club and tournament results of participants in the events of the Torneo di Spada league. Each person
        has a profile that summarises these results over all years, with club history, statistics, record against opponents
        and all individual fights. Each club has an overview of its fencers with simple statistics. If you do not want to appear here, write to
        <a href="mailto:events@schildwache-potsdam.de">events@schildwache-potsdam.de</a>.</p>
      <p>Further information (German): <a href="https://schildwache-potsdam.de/datenschutzhinweise">privacy notice of
        Schildwache Potsdam e.V.</a></p>`,
};
