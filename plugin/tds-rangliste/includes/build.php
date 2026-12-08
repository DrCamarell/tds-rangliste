<?php
/*
 * Compute all rankings from the stored exports and the settings (port of build.py of the Python version, which
 * stays the reference: tests/parity_test.py compares the complete page data). Result: the DATA object of the page
 * (uploads/tds-rangliste/data.json) and the check report (option tdsr_report).
 * Order matters: iteration orders follow the Python dicts so that ties come out the same.
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/rating.php';

const TDSR_LABELS = ['seitschwert_open' => 'Seitschwert Offen', 'seitschwert_damen' => 'Seitschwert Damen+',
    'rapier_open' => 'Rapier Offen', 'rapier_damen' => 'Rapier Damen+'];
const TDSR_SEP = "\x1f";

function tdsr_words(string $s): array {
    return preg_split('/\s+/u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
}

function tdsr_clean($name): string {
    return implode(' ', tdsr_words((string) ($name ?? '')));
}

function tdsr_norm($name): string {
    $s = mb_strtolower(implode(' ', tdsr_words((string) $name)), 'UTF-8');
    $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    if (class_exists('Normalizer')) {
        $s = preg_replace('/\p{Mn}/u', '', Normalizer::normalize($s, Normalizer::FORM_KD));
    } else {
        $s = remove_accents($s);
    }
    return implode(' ', tdsr_words(preg_replace('/[^\w\s]/u', ' ', $s)));
}

function tdsr_club_key($club): string {
    return implode(' ', tdsr_words(preg_replace('/\b(e v|ev)\b/u', ' ', tdsr_norm($club))));
}

function tdsr_with_year(string $name, string $date): string {
    $year = substr($date, 0, 4);
    $w = tdsr_words($name);
    if ($year === '' || str_contains($name, $year) || end($w) === substr($year, 2)) {
        return $name;
    }
    return "$name ($year)";
}

function tdsr_date(string $s): string {
    return strlen($s) >= 10 ? substr($s, 8, 2) . '.' . substr($s, 5, 2) . '.' . substr($s, 0, 4) : $s;
}

/** Real event dates: 17.01.2026 or 17.–18.01.2026. */
function tdsr_date_range(string $first, string $last): string {
    if ($last === '' || $last === $first) return tdsr_date($first);
    if (substr($first, 0, 7) === substr($last, 0, 7)) return substr($first, 8, 2) . '.–' . tdsr_date($last);
    if (substr($first, 0, 4) === substr($last, 0, 4)) return substr($first, 8, 2) . '.' . substr($first, 5, 2) . '.–' . tdsr_date($last);
    return tdsr_date($first) . '–' . tdsr_date($last);
}

/** Most frequent key of a counter (first inserted wins a tie, like Counter.most_common). */
function tdsr_most_common(array $counter): ?string {
    $best = null;
    $n = 0;
    foreach ($counter as $k => $c) {
        if ($c > $n) {
            $best = (string) $k;
            $n = $c;
        }
    }
    return $best;
}

/** Union-find over normalized names; links from the name variants and HEMA Ratings IDs. */
class TDSR_Persons {
    public array $parent = [];
    public array $spellings = [];
    public array $canonical = [];
    private array $cache = [];

    public function find($k): string {
        $k = (string) $k;
        if (!array_key_exists($k, $this->parent)) {
            $this->parent[$k] = $k;
        }
        while ((string) $this->parent[$k] !== $k) {
            $this->parent[$k] = $this->parent[(string) $this->parent[$k]];
            $k = (string) $this->parent[$k];
        }
        return $k;
    }

    public function union($a, $b): void {
        $ra = $this->find($a);
        $rb = $this->find($b);
        if ($ra !== $rb) {
            $this->parent[$rb] = $ra;
        }
        $this->cache = [];
    }

    public function spell(string $k, string $name): void {
        $this->spellings[$k][$name] = ($this->spellings[$k][$name] ?? 0) + 1;
        $this->cache = [];
    }

    public function display(string $root): string {
        if (isset($this->canonical[$root])) {
            return $this->canonical[$root];
        }
        if (!isset($this->cache[$root])) {
            $c = [];
            foreach (array_keys($this->parent) as $k) {
                if ($this->find($k) === $root) {
                    foreach ($this->spellings[(string) $k] ?? [] as $s => $n) {
                        $c[$s] = ($c[$s] ?? 0) + $n;
                    }
                }
            }
            $this->cache[$root] = tdsr_most_common($c) ?? $root;
        }
        return $this->cache[$root];
    }
}

/** Club spellings: same key -> one club; display = vereine "varianten" target or most frequent spelling. */
class TDSR_Clubs {
    public array $alias = [];
    public array $canonical = [];
    public array $spellings = [];

    public function __construct(array $varianten) {
        foreach ($varianten as $v => $c) {
            $this->alias[tdsr_club_key($v)] = tdsr_club_key($c);
            $this->canonical[tdsr_club_key($c)] = (string) $c;
        }
    }

    private function one(string $club): string {
        $k = tdsr_club_key($club);
        return (string) ($this->alias[$k] ?? $k);
    }

    private function parts(string $club): array {
        return array_values(array_filter(array_map('trim', explode('/', $club)), fn($x) => $x !== ''));
    }

    public function key(string $club): string {
        foreach ($this->parts($club) as $part) {
            $k = $this->one($part);
            $this->spellings[$k][$part] = ($this->spellings[$k][$part] ?? 0) + 1;
        }
        return $this->alias_key($club);
    }

    public function alias_key(string $club): string {
        $keys = [];
        foreach ($this->parts($club) as $part) {
            $keys[$this->one($part)] = true;
        }
        return implode('|', array_map('strval', array_keys($keys)));
    }

    public function display(string $k): string {
        if (str_contains($k, '|')) {
            return implode(' / ', array_map([$this, 'display'], explode('|', $k)));
        }
        if (!empty($this->canonical[$k])) {
            return $this->canonical[$k];
        }
        return isset($this->spellings[$k]) ? (string) tdsr_most_common($this->spellings[$k]) : '';
    }
}

/** Category export -> [bouts, ranking]; ranking: [number => cards] in sheet order. */
function tdsr_load_category(string $path): array {
    $sh = tdsr_xlsx_read($path);
    $bouts = [];
    $section = 'Pool';
    foreach (array_slice($sh['Bouts'] ?? [], 1) as $r) {
        if (isset($r[0]) && (is_int($r[0]) || is_float($r[0]))) {
            $bouts[] = ['section' => $section, 'n1' => (int) $r[0], 'name1' => tdsr_clean($r[1] ?? ''), 'team1' => tdsr_clean($r[2] ?? ''),
                'n2' => (int) ($r[3] ?? 0), 'name2' => tdsr_clean($r[4] ?? ''), 'team2' => tdsr_clean($r[5] ?? ''),
                'bout' => $r[6] ?? null, 'p1' => $r[7] ?? null, 'p2' => $r[8] ?? null, 'dt' => (string) ($r[9] ?? '')];
        } elseif ($r && array_filter($r, fn($v) => $v !== null && $v !== '')) {
            $section = tdsr_clean($r[0] ?? '');
        }
    }
    $ranking = [];
    foreach (array_slice($sh['Ranking'] ?? [], 1) as $r) {
        if (!$r || !isset($r[1])) {
            continue;
        }
        $raw = [];
        foreach ([4, 5, 6] as $i) {
            $raw[] = preg_match('/\((\d+)\)/', (string) ($r[$i] ?? ''), $m) ? (int) $m[1] : null;
        }
        $cards = array_map('intval', explode('|', (string) (($r[7] ?? null) ?: '0|0|0')));
        $ranking[(int) $r[1]] = ['raw' => $raw, 'cards' => $cards, 'name' => tdsr_clean($r[2] ?? '')];
    }
    return [$bouts, $ranking];
}

function tdsr_load_hema_ids(string $path): array {
    if ($path === '' || !is_file($path)) {
        return [];
    }
    $rows = tdsr_xlsx_read($path)['Fighters'] ?? [];
    if (!$rows) {
        return [];
    }
    $col = array_flip(array_map('strval', $rows[0]));
    $out = [];
    foreach (array_slice($rows, 1) as $r) {
        $hid = $r[$col['HEMA Ratings ID']] ?? null;
        $name = $r[$col['Name']] ?? null;
        if ($name && !in_array($hid, [null, '', 0, '0'], true)) {
            $out[tdsr_norm($name)] = trim((string) $hid);
        }
    }
    return $out;
}

function tdsr_tref(array $e): string {
    return $e['source'] !== '' && $e['source_id'] ? $e['source'] . '/' . $e['source_id'] : 'wp/' . $e['id'];
}

/**
 * Everything build.py computes. Returns ['data' => DATA object of the page, 'report' => [section => lines]].
 */
function tdsr_compute(): array {
    $cfg = tdsr_config();
    $varianten = $cfg['personen']['varianten'] ?? [];
    $alternativ = $cfg['vereine']['alternativnamen'] ?? [];
    $logos = $cfg['logos']['logos'] ?? [];
    $doppelt = $cfg['mitgliedschaften']['doppelt'] ?? [];
    $clubs = new TDSR_Clubs($cfg['vereine']['varianten'] ?? []);
    $ausschluss = array_map('tdsr_norm', $cfg['ausschluss']['personen'] ?? []);
    $anonym = array_map('tdsr_norm', $cfg['ausschluss']['anonym'] ?? []);

    $rep = [];
    $persons = new TDSR_Persons();
    foreach ($varianten as $v => $c) {
        $persons->union(tdsr_norm($c), tdsr_norm($v));
        $persons->canonical[$persons->find(tdsr_norm($c))] = (string) $c;
    }

    $events = array_values(array_filter(tdsr_events(), fn($e) => (int) $e['counts'] === 1));
    usort($events, fn($a, $b) => (int) $a['id'] <=> (int) $b['id']);   // order of turniere.yml at the migration
    $standorte = [];

    // 1) read all bouts of counted events
    $loaded = [];   // [tref, title, date, key, cid, cname, bouts, ranking, stages setting]
    $hema = [];
    $tdates = [];
    foreach ($events as $t) {
        $tref = tdsr_tref($t);
        if ($t['location'] !== '') {
            $standorte[$tref] = $t['location'];
        }
        foreach (tdsr_load_hema_ids($t['hema_file'] ? tdsr_raw_path($t['hema_file']) : '') as $name_k => $hid) {
            $hema[$hid][$name_k] = true;
        }
        $dates = [];
        $mine = [];
        foreach (tdsr_categories((int) $t['id']) as $k) {
            if ($k['ranking'] === '') {
                $rep['Fehlende Daten'][] = "{$t['name']}: Kategorie „{$k['name']}“ ist keiner Rangliste zugeordnet";
                continue;
            }
            if ($k['ranking'] === 'ignorieren') {
                continue;
            }
            $key = $k['ranking'] !== 'extra' ? $k['ranking'] : 'extra:' . $k['discipline'];
            if ($k['file'] === '' || !is_file(tdsr_raw_path($k['file']))) {
                $rep['Fehlende Daten'][] = "{$t['name']}: „{$k['name']}“ – kein Export; Gänge fehlen in der Wertung";
                continue;
            }
            [$bouts, $ranking] = tdsr_load_category(tdsr_raw_path($k['file']));
            foreach ($bouts as $b) {
                if ($b['dt'] !== '') {
                    $dates[] = substr($b['dt'], 0, 10);
                }
            }
            $mine[] = count($loaded);
            $loaded[] = [$tref, $t['name'], null, $key, (int) $k['id'], $k['name'], $bouts, $ranking,
                json_decode((string) $k['stages'], true) ?: []];
        }
        $per_day = array_count_values($dates);
        $limit = max(3, 0.02 * count($dates));
        $days = array_keys(array_filter($per_day, fn($n) => $n >= $limit));
        sort($days, SORT_STRING);
        foreach ($per_day as $d => $n) {
            if (!in_array($d, $days, true)) {
                $rep['Datum'][] = "{$t['name']}: $n Gänge mit Zeitstempel $d (nicht als Turniertag gewertet)";
            }
        }
        $first = $days ? (string) $days[0] : (string) ($t['date'] ?? '');
        $tdates[$tref] = [$first, $days ? (string) end($days) : $first];
        if ($days && (string) $t['date'] !== $first) {
            $rep['Datum'][] = "{$t['name']}: eingetragenes Datum {$t['date']}, erster Gefechtstag $first";
        }
        foreach ($mine as $i) {
            $loaded[$i][1] = tdsr_with_year($t['name'], $first);
            $loaded[$i][2] = $first;
        }
    }
    $first_of = [];   // tref -> [title, date] of its first loaded row
    foreach ($loaded as $row) {
        $first_of[$row[0]] ??= [$row[1], $row[2]];
    }

    foreach ($hema as $hid => $names) {
        $names = array_map('strval', array_keys($names));
        sort($names, SORT_STRING);
        foreach (array_slice($names, 1) as $n) {
            $persons->union($names[0], $n);
        }
        if (count($names) > 1) {
            $rep['Zusammengeführt über HEMA-Ratings-ID'][] = "ID $hid: " . implode(' = ', $names);
        }
    }

    // 2) aggregate
    $entries = [];      // "year SEP key" -> [root => [tref => Entry]]
    $cards = [];        // "tref SEP root" -> [y, r, b]
    $team = [];         // root -> [date, club key]
    $raw_fights = [];   // [tref, key, section, root_a, root_b, [a1, b1, ...]]
    $fight_cids = [];
    $cat_ids = [];
    $stages = [];       // "tref SEP key" -> lists of persons in ranking order
    $phases = [];
    $ko_settings = [];
    foreach ($loaded as [$tref, $tname, $date, $key, $cid, $cname, $bouts, $ranking, $setting]) {
        $year = substr($date, 0, 4);
        $tk = $tref . TDSR_SEP . $key;
        $fid = [];
        foreach ($bouts as $b) {
            foreach ([[$b['n1'], $b['name1'], $b['team1']], [$b['n2'], $b['name2'], $b['team2']]] as [$n, $nm, $tm]) {
                $k = tdsr_norm($nm);
                $persons->spell($k, $nm);
                $fid[$n] = $k;
                $ck = $clubs->key($tm);
                $root = $persons->find($k);
                if (strcmp($team[$root][0] ?? '', $date) <= 0) {
                    $team[$root] = [$date, $ck];
                }
            }
        }
        $yk = $year . TDSR_SEP . $key;
        $entries[$yk] ??= [];
        $bucket = &$entries[$yk];
        $fights = [];
        $fight_pair = [];
        $stats = [];   // pool round only, for the cross-check with sheet "Ranking"
        foreach ($bouts as $b) {
            $p1 = $b['p1'];
            $p2 = $b['p2'];
            $where = "$tname / $cname / {$b['section']}: {$b['name1']} – {$b['name2']}, Gang {$b['bout']}";
            if (!is_int($p1) || !is_int($p2) || $p1 < 0 || $p1 > 3 || $p2 < 0 || $p2 > 3) {
                $rep['Ungültige Punkte'][] = "$where: {$p1}:{$p2} (als 0 gewertet, wenn leer)";
                $p1 = (int) ($p1 ?: 0);
                $p2 = (int) ($p2 ?: 0);
            }
            if ($p1 === 0 && $p2 === 0) {
                $rep['0:0-Gänge (wie gespeichert; bis 29.11.2026 für beide unbeschadet)'][] = $where;
            }
            $lo = min($b['n1'], $b['n2']);
            $hi = max($b['n1'], $b['n2']);
            $fkey = $tref . TDSR_SEP . $cid . TDSR_SEP . $b['section'] . TDSR_SEP . $lo . TDSR_SEP . $hi;
            $fights[$fkey][] = $b;
            $fight_pair[$fkey] = $lo === $hi ? [$lo] : [$lo, $hi];
            foreach ([[$b['n1'], $p1, $p2, $b['team1']], [$b['n2'], $p2, $p1, $b['team2']]] as [$me, $m, $th, $tm]) {
                $root = $persons->find($fid[$me]);
                $bucket[$root][$tref] ??= new TDSR_Entry($tref, $tname, $date);
                $e = $bucket[$root][$tref];
                $e->add($m, $th, $fkey);
                $e->verein = $clubs->alias_key($tm) ?: $e->verein;
                if ($b['section'] === 'Pool') {
                    $stats[$me] ??= [0, 0, 0];
                    $stats[$me][0] += (int) ($th === 0);
                    $stats[$me][1] += $m;
                    $stats[$me][2] += (int) ($m === 3);
                }
            }
        }
        foreach ($fights as $fkey => $bs) {
            if (count($fight_pair[$fkey]) !== 2) {
                continue;
            }
            $first = $bs[0]['n1'];
            $sorted = $bs;
            usort($sorted, fn($x, $y) => ($x['bout'] ?: 0) <=> ($y['bout'] ?: 0));
            $pts = [];
            foreach ($sorted as $b) {
                $m = (int) ($b['p1'] ?: 0);
                $th = (int) ($b['p2'] ?: 0);
                array_push($pts, ...($b['n1'] === $first ? [$m, $th] : [$th, $m]));
            }
            $other = $fight_pair[$fkey][0] === $first ? $fight_pair[$fkey][1] : $fight_pair[$fkey][0];
            $raw_fights[] = [$tref, $key, $bs[0]['section'], $persons->find($fid[$first]), $persons->find($fid[$other]), $pts];
            $fight_cids[] = $cid;
        }
        // fight result per legacy rule: unharmed, then points, then 3-pointers within the fight
        foreach ($fights as $fkey => $bs) {
            if (count($fight_pair[$fkey]) !== 2) {
                continue;
            }
            $st = [];
            foreach ($fight_pair[$fkey] as $n) {
                $st[$n] = [0, 0, 0];
            }
            foreach ($bs as $b) {
                $x = (int) ($b['p1'] ?: 0);
                $y = (int) ($b['p2'] ?: 0);
                foreach ([[$b['n1'], $x, $y], [$b['n2'], $y, $x]] as [$me, $m, $th]) {
                    $st[$me][0] += (int) tdsr_unharmed($m, $th, $date);
                    $st[$me][1] += $m;
                    $st[$me][2] += (int) ($m === 3);
                }
            }
            [$a, $c] = $fight_pair[$fkey];
            foreach ([[$a, $c], [$c, $a]] as [$me, $opp]) {
                $bucket[$persons->find($fid[$me])][$tref]->res[tdsr_lcmp($st[$me], $st[$opp]) <=> 0]++;
            }
        }
        // incomplete fights: fewer bouts than usual in that section
        $by_sec = [];
        foreach ($fights as $fkey => $bs) {
            $by_sec[$bs[0]['section']][] = count($bs);
        }
        foreach ($fights as $fkey => $bs) {
            $usual = tdsr_most_common(array_count_values($by_sec[$bs[0]['section']]));
            if (count($bs) < (int) $usual) {
                $rep['Unvollständige Gefechte'][] = "$tname / $cname / {$bs[0]['section']}: {$bs[0]['name1']} – {$bs[0]['name2']}: "
                    . count($bs) . " statt $usual Gängen";
            }
        }
        $order = [];
        foreach (array_keys($ranking) as $num) {
            if (isset($fid[$num])) {
                $order[] = $fid[$num];
            }
        }
        $rest = array_diff(array_unique(array_map('strval', $fid)), array_map('strval', $order));
        sort($rest, SORT_STRING);
        $roots = [];
        foreach (array_merge($order, $rest) as $k) {
            $roots[$persons->find($k)] = true;
        }
        $stages[$tk][] = array_map('strval', array_keys($roots));
        $in_pool = [];
        foreach ($fights as $fkey => $bs) {
            if ($bs[0]['section'] === 'Pool' && count($fight_pair[$fkey]) === 2) {
                [$lo, $hi] = $fight_pair[$fkey];
                $in_pool[] = [$persons->find($fid[$lo]), $persons->find($fid[$hi]), count($bs)];
            }
        }
        if (!$setting) {
            $rep['Fehlende Daten'][] = "$tname: „{$cname}“ – Vorgabe der Gänge fehlt";
        }
        $members = [];
        foreach ($in_pool as [$a, $b]) {
            $members[$a] = true;
            $members[$b] = true;
        }
        $phases[$tk][] = [$members, $in_pool, $setting['Round Robin'] ?? null];
        $cat_ids[$tk][] = $cid;
        $sections = [];
        foreach ($fights as $bs) {
            $sections[$bs[0]['section']] = true;
        }
        foreach (array_keys($sections) as $section) {
            if ($section !== 'Pool' && isset($setting[$section])) {
                $ko_settings[$tk][$section] = $setting[$section];
            }
        }
        foreach ($ranking as $num => $r) {
            $own = $stats[$num] ?? [0, 0, 0];
            if ($r['raw'] !== $own) {
                $rep['Gegenprobe Blatt „Ranking“'][] = "$tname / $cname: {$r['name']} – Ranking U/P/3 = " . implode('/', array_map('strval', $r['raw']))
                    . ', aus Gängen ' . implode('/', $own);
            }
            if (!empty($fid[$num])) {
                $ck = $tref . TDSR_SEP . $persons->find($fid[$num]);
                $old = $cards[$ck] ?? [0, 0, 0];
                $cards[$ck] = array_map('max', $old, array_pad($r['cards'], 3, 0));
            }
        }
        unset($bucket);
    }
    foreach ($cards as $ck => $c) {
        if (array_sum($c)) {
            [$tref, $root] = explode(TDSR_SEP, $ck);
            $rep['Karten (nur Anzeige, T8)'][] = "$tref: " . $persons->display($root) . " – " . implode('|', $c);
        }
    }

    // name variant suggestions (similar_text instead of difflib: suggestions only)
    $roots = [];
    foreach (array_keys($persons->spellings) as $k) {
        $roots[$persons->find((string) $k)] = true;
    }
    $roots = array_map('strval', array_keys($roots));
    sort($roots, SORT_STRING);
    $tokens = fn($x) => implode(' ', (function ($w) { sort($w, SORT_STRING); return $w; })(explode(' ', $x)));
    foreach ($roots as $i => $a) {
        for ($j = $i + 1, $n = count($roots); $j < $n; $j++) {
            $b = $roots[$j];
            similar_text($a, $b, $pct);
            if ($pct >= 85 || $tokens($a) === $tokens($b)) {
                $rep['Mögliche Schreibvarianten (Personen)'][] = '„' . $persons->display($a) . '“ ↔ „' . $persons->display($b) . '“';
            }
        }
    }
    $ckeys = array_values(array_filter(array_map('strval', array_keys($clubs->spellings)), fn($k) => $k !== ''));
    sort($ckeys, SORT_STRING);
    foreach ($ckeys as $i => $a) {
        for ($j = $i + 1, $n = count($ckeys); $j < $n; $j++) {
            $b = $ckeys[$j];
            similar_text($a, $b, $pct);
            if ($pct >= 80 || (min(strlen($a), strlen($b)) >= 6 && (str_contains($a, $b) || str_contains($b, $a)))) {
                $rep['Mögliche Schreibvarianten (Vereine)'][] = '„' . $clubs->display($a) . '“ ↔ „' . $clubs->display($b) . '“';
            }
        }
        if (count($clubs->spellings[$a]) > 1) {
            $other = array_filter(array_map('strval', array_keys($clubs->spellings[$a])), fn($x) => $x !== $clubs->display($a));
            $rep['Vereine automatisch angeglichen'][] = '„' . $clubs->display($a) . '“ ← „' . implode('“, „', $other) . '“';
        }
    }

    // placing, round format and stage reached per tournament
    $formats = [];
    $knockout = [];
    foreach ($raw_fights as [$tref, $key, $section, $a, $b, $pts]) {
        if ($section !== 'Pool') {
            $knockout[$tref . TDSR_SEP . $key][] = [$section, $a, $b, tdsr_pairs_of($pts)];
        }
    }
    $year_of = fn(string $tref) => substr($first_of[$tref][1], 0, 4);
    foreach ($stages as $tk => $st) {
        [$tref, $key] = explode(TDSR_SEP, $tk, 2);
        $ko = $knockout[$tk] ?? [];
        $place = tdsr_placings($st, $ko, $first_of[$tref][1]);
        $elimination = array_map(fn($k) => [$k[0], $k[1], $k[2], count($k[3])], $ko);
        $formats["$tref|$key"] = $form = tdsr_describe($phases[$tk], $elimination, $ko_settings[$tk] ?? []);
        $stage = tdsr_stages($phases[$tk], $elimination);
        foreach ($form['phasen'] as $p) {
            if (!$p['voll']) {
                $rep['Unvollständige Pools'][] = "$tref / $key: nicht jede Paarung eines Pools wurde gefochten";
                break;
            }
        }
        $yk = $year_of($tref) . TDSR_SEP . $key;
        foreach ($place as $root => $p) {
            $e = $entries[$yk][(string) $root][$tref] ?? null;
            if ($e) {
                $e->platz = $p;
                $e->feld = count($place);
                $e->stufe = (string) ($stage[$root] ?? '');
            }
        }
    }

    // values per pool phase, for the intermediate rankings
    $phase_of = [];
    foreach ($phases as $tk => $found) {
        foreach (tdsr_phase_order($found) as $nr => $i) {
            $phase_of[$tk . TDSR_SEP . $cat_ids[$tk][$i]] = $nr;
        }
    }
    $fight_phase = [];
    foreach ($raw_fights as $nr => [$tref, $key, $section, $a, $b, $pts]) {
        $phase = $section === 'Pool' ? ($phase_of[$tref . TDSR_SEP . $key . TDSR_SEP . $fight_cids[$nr]] ?? null) : null;
        $fight_phase[] = $phase;
        if ($phase === null) {
            continue;
        }
        $yk = $year_of($tref) . TDSR_SEP . $key;
        $bouts = tdsr_pairs_of($pts);
        $rev = array_map(fn($x) => [$x[1], $x[0]], $bouts);
        foreach ([[$a, $bouts], [$b, $rev]] as [$root, $own]) {
            $whole = $entries[$yk][$root][$tref];
            $whole->phasen[$phase] ??= new TDSR_Entry($tref, '', $whole->date);
            $part = $whole->phasen[$phase];
            foreach ($own as [$m, $th]) {
                $part->add($m, $th, $nr);
            }
            $part->res[tdsr_fight_result($own, $whole->date)]++;
        }
    }

    $hidden = [];
    foreach (array_merge($ausschluss, $anonym) as $n) {
        $hidden[$persons->find($n)] = true;
    }
    $excluded = [];
    foreach ($ausschluss as $n) {
        $excluded[$persons->find($n)] = true;
    }
    $anon_roots = [];
    foreach ($anonym as $n) {
        $anon_roots[$persons->find($n)] = true;
    }
    $shown = fn($root) => isset($hidden[$root]) ? 'Anonymous' : $persons->display((string) $root);

    // pools per phase, members in the order of the tournament software, equal rates share the rank
    $pool_tables = [];
    foreach ($phases as $tk => $found) {
        [$tref, $key] = explode(TDSR_SEP, $tk, 2);
        $yk = $year_of($tref) . TDSR_SEP . $key;
        $per_phase = [];
        foreach (tdsr_phase_order($found) as $nr => $i) {
            $sheet = array_values(array_filter($stages[$tk][$i], fn($x) => isset($found[$i][0][$x])));
            $pos = array_flip($sheet);
            $parts = array_map(fn($c) => array_map('strval', array_keys($c[0])), tdsr_components(tdsr_pairs($found[$i][1])));
            $minpos = fn($g) => min(array_map(fn($x) => $pos[$x] ?? 1e9, $g));
            usort($parts, fn($g, $h) => $minpos($g) <=> $minpos($h));
            $tables = [];
            foreach ($parts as $g) {
                usort($g, fn($x, $y) => ($pos[$x] ?? 1e9) <=> ($pos[$y] ?? 1e9));
                $rank = 0;
                $rows = [];
                foreach ($g as $n => $x) {
                    $q = $entries[$yk][$x][$tref]->phasen[$nr]->quotas();
                    if (!$n || tdsr_tcmp($q, $entries[$yk][$g[$n - 1]][$tref]->phasen[$nr]->quotas()) !== 0) {
                        $rank = $n + 1;
                    }
                    $rows[] = [$shown($x), $rank];
                }
                $tables[] = $rows;
            }
            $per_phase[] = $tables;
        }
        $pool_tables["$tref|$key"] = $per_phase;
    }

    // standing after each pool phase (stage buttons)
    foreach ($phases as $tk => $found) {
        [$tref, $key] = explode(TDSR_SEP, $tk, 2);
        $yk = $year_of($tref) . TDSR_SEP . $key;
        $lists = [];
        foreach (tdsr_phase_order($found) as $i) {
            $lists[] = array_values(array_filter($stages[$tk][$i], fn($x) => isset($found[$i][0][$x])));
        }
        $steps = ['vor' => array_slice($lists, 0, 1)];
        if (count($lists) > 1) {
            $steps['pools'] = $lists;
        }
        foreach ($steps as $step => $upto) {
            foreach (tdsr_placings($upto, []) as $root => $p) {
                $e = $entries[$yk][(string) $root][$tref] ?? null;
                if ($e) {
                    $e->zwischen[$step] = $p;
                }
            }
        }
    }

    // confirmed by the PO: qualified for the next round but did not fence in it
    foreach ($cfg['runden']['nicht_weiter_angetreten'] ?? [] as $case) {
        $year = isset($first_of[$case['event']]) ? $year_of($case['event']) : '';
        $e = $entries[$year . TDSR_SEP . $case['turnier']][$persons->find(tdsr_norm($case['name']))][$case['event']] ?? null;
        if ($e && $e->stufe === 'pool') {
            $e->stufe = 'withdrawn';
        } else {
            $rep['Fehlende Daten'][] = "Rückzug „{$case['name']}“ bei {$case['event']}: kein passender Eintrag";
        }
    }

    // placings for the DDHF export, with the club as registered at the event (before the membership rule)
    $export = [];
    foreach ($stages as $tk => $st) {
        [$tref, $key] = explode(TDSR_SEP, $tk, 2);
        $yk = $year_of($tref) . TDSR_SEP . $key;
        $place = [];
        foreach ($entries[$yk] as $root => $by_t) {
            if (isset($by_t[$tref])) {
                $place[(string) $root] = $by_t[$tref]->platz;
            }
        }
        $rang = tdsr_split_ties($place, $st);
        $rows = [];
        foreach ($entries[$yk] as $root => $by_t) {
            if (!isset($by_t[$tref])) {
                continue;
            }
            $root = (string) $root;
            $e = $by_t[$tref];
            $secret = isset($hidden[$root]);
            $rows[] = ['platz' => $e->platz, 'rang' => $rang[$root], 'anonym' => $secret, 'name' => $secret ? '' : $persons->display($root),
                'verein' => $secret ? '' : $clubs->display($e->verein), 'stufe' => $e->stufe];
        }
        usort($rows, fn($a, $b) => ($a['rang'] <=> $b['rang']) ?: strcmp($a['name'], $b['name']));
        $export[] = ['event' => $tref, 'titel' => $first_of[$tref][0], 'datum' => $tdates[$tref][0], 'turnier' => $key,
            'label' => TDSR_LABELS[$key] ?? $key, 'feld' => count($rows), 'format' => $formats["$tref|$key"], 'rows' => $rows];
    }

    // membership: a newly registered club applies from then on
    $as_registered = [];
    foreach ($cfg['mitgliedschaften']['wie_gemeldet'] ?? [] as $n) {
        $as_registered[$persons->find(tdsr_norm($n))] = true;
    }
    $history = [];
    foreach ($entries as $yk => $bucket) {
        if (str_ends_with($yk, ' Team')) {
            continue;
        }
        foreach ($bucket as $root => $by_t) {
            foreach ($by_t as $tref => $e) {
                $history[(string) $root][$e->date . TDSR_SEP . $tref][] = $e;
            }
        }
    }
    foreach ($history as $root => $per_event) {
        $order = array_map('strval', array_keys($per_event));
        sort($order, SORT_STRING);
        $regs = [];
        foreach ($order as $ev) {
            $r = [];
            foreach ($per_event[$ev] as $e) {
                foreach (explode('|', $e->verein) as $k) {
                    if ($k !== '') {
                        $r[$k] = true;
                    }
                }
            }
            $regs[] = array_map('strval', array_keys($r));
        }
        $eff = isset($as_registered[$root]) ? $regs : tdsr_effective($regs);
        foreach ($order as $i => $ev) {
            if ($eff[$i]) {
                foreach ($per_event[$ev] as $e) {
                    $e->verein = implode('|', $eff[$i]);
                }
            }
        }
        if ($eff && end($eff)) {
            $team[(string) $root] = [explode(TDSR_SEP, end($order))[0], implode('|', end($eff))];
        }
    }

    // all-time list: same entries, grouped by ranking across all years
    $alltime = [];
    foreach ($entries as $yk => $bucket) {
        $key = explode(TDSR_SEP, $yk, 2)[1];
        foreach ($bucket as $root => $by_t) {
            foreach ($by_t as $tref => $e) {
                $alltime['ewig' . TDSR_SEP . $key][(string) $root][$tref] = $e;
            }
        }
    }
    foreach ($alltime as $yk => $bucket) {
        $entries[$yk] = $bucket;
    }

    // 4) rankings
    $season = '';
    $latest_day = $latest = '';
    foreach ($entries as $yk => $bucket) {
        $year = explode(TDSR_SEP, $yk, 2)[0];
        if ($year !== 'ewig' && strcmp($year, $season) > 0) {
            $season = $year;
        }
        foreach ($bucket as $by_t) {
            foreach ($by_t as $e) {
                if (strcmp($e->date, $latest_day) > 0 || ($e->date === $latest_day && strcmp($e->turnier, $latest) > 0)) {
                    $latest_day = $e->date;
                    $latest = $e->turnier;
                }
            }
        }
    }
    $jahre = [];
    foreach ($entries as $yk => $bucket) {
        [$year, $key] = explode(TDSR_SEP, $yk, 2);
        $n = $year === 'ewig' ? TDSR_BEST_OF_ALLTIME : TDSR_BEST_OF;
        $rows = [];
        foreach ($bucket as $root => $by_t) {
            $root = (string) $root;
            if (isset($excluded[$root])) {
                continue;
            }
            $anon = isset($anon_roots[$root]);
            [$counted, $sums] = tdsr_best(array_values($by_t), $n);
            $vereine = [];
            $karten_t = [];
            foreach ($by_t as $tref => $e) {
                $vereine[$tref] = $anon ? '' : $clubs->display($e->verein);
                $karten_t[$tref] = $cards[$tref . TDSR_SEP . $root] ?? [0, 0, 0];
            }
            $current = $clubs->display($team[$root][1] ?? '');
            $listed = $doppelt[$persons->display($root)] ?? [];
            if ($listed) {
                $current = implode(' / ', array_values(array_unique(array_merge(
                    array_values(array_filter(explode(' / ', $current), fn($c) => $c !== '')), $listed))));
            }
            $es = array_values($by_t);
            usort($es, fn($a, $b) => strcmp($a->date, $b->date));
            $rows[] = ['vereine_t' => $vereine, 'name' => $anon ? 'Anonymous' : $persons->display($root), 'verein' => $anon ? '' : $current,
                'sums' => $sums, 'counted' => $counted, 'entries' => $es,
                'gefechte' => array_sum(array_map(fn($e) => $e->gefechte(), $es)), 'karten_t' => $karten_t,
                'karten' => array_map(fn($i) => array_sum(array_column($karten_t, $i)), [0, 1, 2])];
        }
        $rated_idx = array_keys(array_filter($rows, fn($r) => (bool) $r['counted']));
        $pl = tdsr_places(array_map(fn($i) => $rows[$i]['sums'], $rated_idx));
        foreach ($rated_idx as $j => $i) {
            $rows[$i]['platz'] = $pl[$j];
        }
        if ($year === $season || $year === 'ewig') {
            foreach (tdsr_places_without(array_map(fn($r) => $r['entries'], $rows), $latest, $n) as $i => $then) {
                $rows[$i]['vorher'] = $then;
            }
        }
        $rated = array_values(array_filter($rows, fn($r) => (bool) $r['counted']));
        usort($rated, fn($a, $b) => ($a['platz'] <=> $b['platz']) ?: strcmp($a['name'], $b['name']));
        $unrated = array_values(array_filter($rows, fn($r) => !$r['counted']));
        usort($unrated, fn($a, $b) => strcmp($a['name'], $b['name']));
        $jahre[$year][$key] = tdsr_table_data(array_merge($rated, $unrated), $tdates);
    }

    $gefechte = [];
    foreach ($raw_fights as $i => [$t, $k, $s, $a, $b, $pts]) {
        $gefechte[] = [$t, $k, $s, $shown($a), $shown($b), $pts, $fight_phase[$i]];
    }
    $names = [];
    foreach ($jahre as $tables) {
        foreach ($tables as $rows) {
            foreach ($rows as $r) {
                $names[$r['name']] = true;
            }
        }
    }
    $logo_dir = wp_upload_dir();
    $logo_urls = [];
    foreach ($logos as $club => $f) {
        if (is_file($logo_dir['basedir'] . '/tds-rangliste/logos/' . $f)) {
            $logo_urls[$club] = $logo_dir['baseurl'] . '/tds-rangliste/logos/' . rawurlencode($f);
        }
    }
    $data = [
        'stand' => wp_date('d.m.Y'), 'labels' => TDSR_LABELS, 'jahre' => $jahre, 'gefechte' => $gefechte,
        'doppelt' => (object) array_filter($doppelt, fn($n) => isset($names[$n]), ARRAY_FILTER_USE_KEY),
        'alternativ' => (object) $alternativ, 'standorte' => (object) $standorte, 'formate' => (object) $formats,
        'pools' => (object) $pool_tables, 'nullNull' => TDSR_ZERO_ZERO_LOST_FROM,
        'neuestes' => $latest === '' ? null : ['tref' => $latest, 'saison' => $season, 'name' => $first_of[$latest][0],
            'datum' => tdsr_date_range(...($tdates[$latest] ?? [$latest_day, $latest_day]))],
        'logos' => (object) $logo_urls,
    ];
    return ['data' => $data, 'report' => $rep, 'placings' => $export, 'counts' => ['events' => count($first_of), 'categories' => count($loaded),
        'bouts' => array_sum(array_map(fn($r) => count($r[6]), $loaded))]];
}

/** [a1, b1, a2, b2, ...] -> [[a1, b1], [a2, b2], ...] */
function tdsr_pairs_of(array $pts): array {
    return array_chunk($pts, 2);
}

function tdsr_sun(int $w, int $d, int $l): string {
    return "$w / $d / $l";
}

function tdsr_clean_sum(array $entries): string {
    return implode(' / ', array_map(fn($i) => array_sum(array_map(fn($e) => $e->clean[$i], $entries)), [0, 1, 2]));
}

/** Rows of one table of the page (port of tds/site.py table_data). */
function tdsr_table_data(array $rows, array $tdates): array {
    $out = [];
    foreach ($rows as $r) {
        $counted = array_map('spl_object_id', $r['counted']);
        [$u, $p, $h] = $r['sums'];
        $es = $r['entries'];
        $tot = new TDSR_Entry('');
        foreach ($es as $e) {
            $tot->n += $e->n; $tot->u += $e->u; $tot->p += $e->p; $tot->h += $e->h;
        }
        [$au, $ap, $ah] = $tot->quotas();
        $has = (bool) $r['counted'];
        $row = array_key_exists('vorher', $r) ? ['vorher' => $r['vorher']] : [];
        $sum_res = fn($k) => array_sum(array_map(fn($e) => $e->res[$k], $es));
        $row += [
            'gaenge' => $tot->n, 'au' => tdsr_de($au), 'ap' => tdsr_de($ap), 'ah' => tdsr_de($ah),
            'sun' => tdsr_sun($sum_res(1), $sum_res(0), $sum_res(-1)), 'clean' => tdsr_clean_sum($es),
            'platz' => $r['platz'] ?? null, 'name' => $r['name'], 'verein' => $r['verein'],
            'score' => $has ? tdsr_de($u) : null, 'sp' => $has ? tdsr_de($p) : null, 'sh' => $has ? tdsr_de($h) : null,
            'gew' => count($r['counted']), 'gefechte' => $r['gefechte'], 'karten' => $r['karten'],
            'turniere' => [],
        ];
        foreach ($es as $e) {
            $phasen = [];
            $nums = array_keys($e->phasen);
            sort($nums);
            foreach ($nums as $i) {
                $x = $e->phasen[$i];
                $phasen[(string) $i] = ['roh' => [$x->u, $x->p, $x->h, $x->n], 'gefechte' => $x->gefechte(),
                    'sun' => tdsr_sun($x->res[1], $x->res[0], $x->res[-1]), 'clean' => tdsr_clean_sum([$x])];
            }
            [$qu, $qp, $qh] = $e->quotas();
            $row['turniere'][] = [
                'verein' => $r['vereine_t'][$e->turnier] ?? '', 'tref' => $e->turnier, 'roh' => [$e->u, $e->p, $e->h, $e->n],
                'platz' => $e->platz ?: null, 'feld' => $e->feld, 'stufe' => $e->stufe, 'zwischen' => (object) $e->zwischen,
                'phasen' => (object) $phasen, 'name' => $e->name,
                'datum' => tdsr_date_range(...($tdates[$e->turnier] ?? [$e->date, $e->date])), 'iso' => $e->date,
                'u' => tdsr_de($qu), 'p' => tdsr_de($qp), 'h' => tdsr_de($qh), 'gefechte' => $e->gefechte(), 'gaenge' => $e->n,
                'sun' => tdsr_sun($e->res[1], $e->res[0], $e->res[-1]), 'clean' => tdsr_clean_sum([$e]),
                'status' => in_array(spl_object_id($e), $counted, true) ? 'zaehlt' : ($e->zaehlt() ? 'gestrichen' : 'unter4'),
                'karten' => $r['karten_t'][$e->turnier] ?? [0, 0, 0],
            ];
        }
        $out[] = $row;
    }
    return $out;
}

/** Compute and store: uploads/tds-rangliste/data.json (public page data), report and counts as options. */
function tdsr_rebuild(): array {
    $t0 = microtime(true);
    $r = tdsr_compute();
    $dir = wp_upload_dir()['basedir'] . '/tds-rangliste';
    wp_mkdir_p($dir);
    $json = wp_json_encode($r['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    file_put_contents("$dir/data.json", $json);
    $meta = $r['counts'] + ['time' => current_time('mysql'), 'seconds' => round(microtime(true) - $t0, 1), 'bytes' => strlen($json)];
    update_option('tdsr_report', $r['report'], false);
    update_option('tdsr_placings', $r['placings'], false);   // DDHF export; not public (names of hidden persons are empty)
    update_option('tdsr_built', $meta, false);
    return $meta;
}
