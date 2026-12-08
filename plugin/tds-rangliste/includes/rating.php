<?php
/*
 * Rating rules T4-T7, A2 (port of tds/rating.py, tds/placing.py, tds/format.py, tds/membership.py of the Python
 * version). Exact arithmetic: rates are fractions [numerator, denominator] of non-negative integers.
 */

defined('ABSPATH') || exit;

const TDSR_MIN_FIGHTS = 4;          // T5
const TDSR_BEST_OF = 3;             // T6
const TDSR_BEST_OF_ALLTIME = 5;     // all-time list (PO 2026-11-29)
const TDSR_ZERO_ZERO_LOST_FROM = '2026-11-30';  // first event date at which 0:0 is lost by both (PO 2026-11-29)
const TDSR_KO_ORDER = ['Sixteenth Final', 'Eighth Final', 'Quarter Final', 'Semi Final', '3rd Place Match', 'Final'];

// ------------------------------------------------------------------ fractions

function tdsr_gcd(int $a, int $b): int {
    while ($b) {
        [$a, $b] = [$b, $a % $b];
    }
    return $a ?: 1;
}

function tdsr_frac(int $n, int $d): array {
    $g = tdsr_gcd($n, $d);
    return [intdiv($n, $g), intdiv($d, $g)];
}

function tdsr_fadd(array $a, array $b): array {
    $g = tdsr_gcd($a[1], $b[1]);
    return tdsr_frac($a[0] * intdiv($b[1], $g) + $b[0] * intdiv($a[1], $g), intdiv($a[1], $g) * $b[1]);
}

/** Exact comparison of two non-negative fractions without overflow (continued fractions). */
function tdsr_fcmp(array $a, array $b): int {
    [$p, $q] = $a;
    [$r, $s] = $b;
    while (true) {
        $ia = intdiv($p, $q);
        $ib = intdiv($r, $s);
        if ($ia !== $ib) {
            return $ia <=> $ib;
        }
        $p -= $ia * $q;
        $r -= $ib * $s;
        if ($p === 0 || $r === 0) {
            return ($p === 0 ? 0 : 1) - ($r === 0 ? 0 : 1);
        }
        // p/q < r/s  <=>  s/r < q/p
        [$p, $q, $r, $s] = [$s, $r, $q, $p];
    }
}

/** Lexicographic comparison of tuples of fractions. */
function tdsr_tcmp(array $a, array $b): int {
    foreach ($a as $i => $x) {
        $c = tdsr_fcmp($x, $b[$i]);
        if ($c) {
            return $c;
        }
    }
    return 0;
}

/** Fraction of 1 -> percent with one decimal, rounded half up (T7), German decimal comma. */
function tdsr_de(array $x): string {
    $t = intdiv(2000 * $x[0] + $x[1], 2 * $x[1]);
    return intdiv($t, 10) . ',' . ($t % 10);
}

/** Lexicographic comparison of int lists (Python list comparison). */
function tdsr_lcmp(array $a, array $b): int {
    foreach ($a as $i => $x) {
        if (!array_key_exists($i, $b)) {
            return 1;
        }
        if ($x !== $b[$i]) {
            return $x <=> $b[$i];
        }
    }
    return count($a) < count($b) ? -1 : 0;
}

// ------------------------------------------------------------------ rating

/** T4: the opponent scored nothing; 0:0 is unharmed for both before TDSR_ZERO_ZERO_LOST_FROM, lost by both after. */
function tdsr_unharmed(int $mine, int $theirs, string $date = ''): bool {
    return $theirs === 0 && ($mine > 0 || strcmp($date, TDSR_ZERO_ZERO_LOST_FROM) < 0);
}

/** One person, one tournament, one ranking (all categories of that ranking merged, A1). */
class TDSR_Entry {
    public int $n = 0;
    public int $u = 0;
    public int $p = 0;
    public int $h = 0;
    public array $fights = [];
    public array $res = [1 => 0, 0 => 0, -1 => 0];
    public array $clean = [0, 0, 0];
    public string $verein = '';
    public int $platz = 0;
    public int $feld = 0;
    public string $stufe = '';
    public array $phasen = [];
    public array $zwischen = [];
    private ?array $q = null;

    public function __construct(public string $turnier, public string $name = '', public string $date = '') {}

    public function add(int $mine, int $theirs, $fight_key): void {
        $this->n++;
        $this->u += (int) tdsr_unharmed($mine, $theirs, $this->date);
        $this->p += $mine;
        $this->h += (int) ($mine === 3);
        $this->clean[0] += (int) ($mine > 0 && !$theirs);
        $this->clean[1] += (int) !$mine;
        $this->clean[2] += (int) ($mine > 0 && $theirs > 0);
        $this->fights[(string) $fight_key] = true;
        $this->q = null;
    }

    public function gefechte(): int {
        return count($this->fights);
    }

    public function zaehlt(): bool {
        return $this->gefechte() >= TDSR_MIN_FIGHTS;
    }

    /** (unbeschadet, punkte, 3-punkte) as fractions of 1 (T4). */
    public function quotas(): array {
        if ($this->q === null) {
            $this->q = $this->n ? [tdsr_frac($this->u, $this->n), tdsr_frac($this->p, 3 * $this->n), tdsr_frac($this->h, $this->n)]
                                : [[0, 1], [0, 1], [0, 1]];
        }
        return $this->q;
    }
}

/** T6: the best n counting tournaments (by U, then P, then H; stable) and the three sums. */
function tdsr_best(array $entries, int $n = TDSR_BEST_OF): array {
    $c = array_values(array_filter($entries, fn($e) => $e->zaehlt()));
    usort($c, fn($a, $b) => tdsr_tcmp($b->quotas(), $a->quotas()));
    $c = array_slice($c, 0, $n);
    $sums = [[0, 1], [0, 1], [0, 1]];
    foreach ($c as $e) {
        foreach ($e->quotas() as $i => $q) {
            $sums[$i] = tdsr_fadd($sums[$i], $q);
        }
    }
    return [$c, $sums];
}

/** A2: place = 1 + number of strictly better rows. */
function tdsr_places(array $sums_list): array {
    $out = [];
    foreach ($sums_list as $s) {
        $p = 1;
        foreach ($sums_list as $o) {
            $p += (int) (tdsr_tcmp($o, $s) > 0);
        }
        $out[] = $p;
    }
    return $out;
}

/** Places of the same ranking without one event (rank changes). */
function tdsr_places_without(array $rows, string $event, int $n): array {
    $results = array_map(fn($entries) => tdsr_best(array_filter($entries, fn($e) => $e->turnier !== $event), $n), $rows);
    $then = tdsr_places(array_map(fn($r) => $r[1], array_values(array_filter($results, fn($r) => (bool) $r[0]))));
    $out = [];
    $i = 0;
    foreach ($results as $r) {
        $out[] = $r[0] ? $then[$i++] : null;
    }
    return $out;
}

// ------------------------------------------------------------------ placing (tds/placing.py)

function tdsr_fight_result(array $bouts, string $date = ''): int {
    $a = [0, 0, 0];
    $b = [0, 0, 0];
    foreach ($bouts as [$x, $y]) {
        $a[0] += (int) tdsr_unharmed($x, $y, $date); $a[1] += $x; $a[2] += (int) ($x === 3);
        $b[0] += (int) tdsr_unharmed($y, $x, $date); $b[1] += $y; $b[2] += (int) ($y === 3);
    }
    return tdsr_lcmp($a, $b) <=> 0;
}

function tdsr_ko_later(string $section, string $prefix): bool {
    $order = ['Sixteenth', 'Eighth', 'Quarter', 'Semi', '3rd Place', 'Final'];
    $rank = -1;
    foreach ($order as $i => $o) {
        if (str_starts_with($section, $o)) {
            $rank = $i;
            break;
        }
    }
    return $rank > array_search($prefix, $order, true);
}

/**
 * stages: one list per category, persons in pool ranking order. knockout: [[section, a, b, [[pa, pb], ...]]].
 * -> [person => place]
 */
function tdsr_placings(array $stages, array $knockout, string $date = ''): array {
    $place = [];
    $put = function ($person, int $p) use (&$place) {
        if (!array_key_exists($person, $place)) {
            $place[$person] = $p;
        }
    };
    $decided = function (callable $filter) use ($knockout, $date): array {
        $out = [];
        foreach ($knockout as [$section, $a, $b, $bouts]) {
            if ($filter($section)) {
                $r = tdsr_fight_result($bouts, $date);
                $out[] = $r >= 0 ? [$a, $b, $r] : [$b, $a, 1];
            }
        }
        return $out;
    };
    foreach ([[1, 'Final'], [3, '3rd Place Match']] as [$first, $name]) {
        foreach ($decided(fn($s) => $s === $name) as [$winner, $loser, $r]) {
            $put($winner, $first);
            $put($loser, $r ? $first + 1 : $first);
        }
    }
    foreach ([['Semi', 3], ['Quarter', 5], ['Eighth', 9], ['Sixteenth', 17]] as [$prefix, $p]) {
        foreach ($decided(fn($s) => str_starts_with($s, $prefix)) as [, $loser, $r]) {
            if (!$r) {
                continue;
            }
            $later = false;
            foreach ($knockout as [$s, $a, $b]) {
                if (((string) $loser === (string) $a || (string) $loser === (string) $b) && tdsr_ko_later($s, $prefix)) {
                    $later = true;
                    break;
                }
            }
            if (!$later) {
                $put($loser, $p);
            }
        }
    }
    $sorted = $stages;
    usort($sorted, fn($x, $y) => count($x) <=> count($y));
    foreach ($sorted as $stage) {
        foreach ($stage as $person) {
            if (!array_key_exists($person, $place)) {
                $taken = array_values($place);
                $p = 1;
                while (count(array_filter($taken, fn($v) => $v <= $p)) >= $p) {
                    $p++;
                }
                $place[$person] = $p;
            }
        }
    }
    return $place;
}

/** Shared places split by the latest pool ranking (DDHF export). */
function tdsr_split_ties(array $place, array $stages): array {
    $sorted = $stages;
    usort($sorted, fn($x, $y) => count($x) <=> count($y));
    $rank = [];
    foreach ($sorted as $i => $stage) {
        foreach ($stage as $n => $person) {
            if (!array_key_exists($person, $rank)) {
                $rank[$person] = [$i, $n];
            }
        }
    }
    $out = [];
    $vals = array_unique(array_values($place));
    sort($vals);
    foreach ($vals as $p) {
        $tied = array_keys(array_filter($place, fn($v) => $v === $p));
        usort($tied, fn($x, $y) => tdsr_lcmp($rank[$x] ?? [count($stages), 0], $rank[$y] ?? [count($stages), 0]));
        foreach ($tied as $n => $x) {
            $out[$x] = $p + $n;
        }
    }
    return $out;
}

// ------------------------------------------------------------------ format (tds/format.py)

/** pairs: [[a, b], ...] -> [[group (person => true), complete round robin], ...] */
function tdsr_components(array $pairs): array {
    $adj = [];
    foreach ($pairs as [$a, $b]) {
        $adj[$a][$b] = true;
        $adj[$b][$a] = true;
    }
    $seen = [];
    $found = [];
    foreach (array_keys($adj) as $start) {
        if (isset($seen[$start])) {
            continue;
        }
        $group = [];
        $todo = [$start];
        while ($todo) {
            $x = array_pop($todo);
            if (!isset($group[$x])) {
                $group[$x] = true;
                foreach (array_keys($adj[$x]) as $y) {
                    $todo[] = $y;
                }
            }
        }
        $seen += $group;
        $full = true;
        foreach (array_keys($group) as $x) {
            $full = $full && count($adj[$x]) === count($group) - 1;
        }
        $found[] = [$group, $full];
    }
    return $found;
}

/** Unique unordered pairs of a phase's fights. */
function tdsr_pairs(array $fights): array {
    $out = [];
    foreach ($fights as [$a, $b]) {
        $k = strcmp((string) $a, (string) $b) < 0 ? "$a\x1f$b" : "$b\x1f$a";
        $out[$k] = [$a, $b];
    }
    return array_values($out);
}

/** Indices of the categories with pool fights, the one with more participants first. */
function tdsr_phase_order(array $phases): array {
    $idx = array_keys(array_filter($phases, fn($p) => (bool) $p[1]));
    usort($idx, fn($i, $j) => count($phases[$j][0]) <=> count($phases[$i][0]));
    return $idx;
}

function tdsr_counter_items(array $values): array {
    $c = array_count_values($values);
    ksort($c);
    return array_map(fn($k, $v) => [$k, $v], array_keys($c), $c);
}

function tdsr_against(array $counts, $setting): array {
    return ['vorgabe' => $setting,
        'mehr' => count(array_filter($counts, fn($n) => $setting && $n > $setting)),
        'weniger' => count(array_filter($counts, fn($n) => $setting && $n < $setting))];
}

function tdsr_ko_index(string $s, int $unknown): int {
    $i = array_search($s, TDSR_KO_ORDER, true);
    return $i === false ? $unknown : $i;
}

/**
 * phases: [[persons (person => true), [[a, b, bouts], ...], bouts set or null]] per category.
 * knockout: [[section, a, b, bouts fought]]. -> ["phasen" => [...], "ko" => [...]]
 */
function tdsr_describe(array $phases, array $knockout, array $ko_settings = []): array {
    $out = ['phasen' => [], 'ko' => []];
    foreach (tdsr_phase_order($phases) as $i) {
        [, $fights, $setting] = $phases[$i];
        $found = array_map(fn($c) => [count($c[0]), $c[1]], tdsr_components(tdsr_pairs($fights)));
        usort($found, fn($x, $y) => [$y[0], (int) $y[1]] <=> [$x[0], (int) $x[1]]);
        $counts = array_map(fn($f) => $f[2], $fights);
        $out['phasen'][] = array_merge(['pools' => array_map(fn($x) => $x[0], $found),
            'voll' => !in_array(false, array_map(fn($x) => $x[1], $found), true),
            'gefechte' => count($fights), 'gaenge' => tdsr_counter_items($counts)], tdsr_against($counts, $setting));
    }
    $sections = array_values(array_unique(array_map(fn($k) => $k[0], $knockout)));
    usort($sections, fn($a, $b) => [tdsr_ko_index($a, 99), $a] <=> [tdsr_ko_index($b, 99), $b]);
    foreach ($sections as $section) {
        $counts = array_values(array_map(fn($k) => $k[3], array_filter($knockout, fn($k) => $k[0] === $section)));
        $out['ko'][] = array_merge(['runde' => $section, 'gefechte' => count($counts), 'gaenge' => tdsr_counter_items($counts)],
            tdsr_against($counts, $ko_settings[$section] ?? null));
    }
    return $out;
}

/** -> [person => stage]: final round reached, "champions", "pool", or "" for a single phase without knockout. */
function tdsr_stages(array $phases, array $knockout): array {
    $ordered = array_values(array_filter($phases, fn($p) => (bool) $p[1]));
    usort($ordered, fn($x, $y) => count($y[0]) <=> count($x[0]));
    $later = [];
    foreach (array_slice($ordered, 1) as $p) {
        $later += $p[0];
    }
    $ko = $knockout;
    usort($ko, fn($a, $b) => tdsr_ko_index($a[0], -1) <=> tdsr_ko_index($b[0], -1));
    $reached = [];
    foreach ($ko as [$section, $a, $b]) {
        $reached[$a] = $section;
        $reached[$b] = $section;
    }
    $plain = count($ordered) < 2 && !$knockout;
    $everyone = [];
    foreach ($phases as $p) {
        $everyone += $p[0];
    }
    $everyone += $reached;
    $out = [];
    foreach (array_keys($everyone) as $x) {
        $out[$x] = $reached[$x] ?? (isset($later[$x]) ? 'champions' : ($plain ? '' : 'pool'));
    }
    return $out;
}

// ------------------------------------------------------------------ membership (tds/membership.py)

/** registrations: chronological lists of club keys. A new club applies from then on. */
function tdsr_effective(array $registrations): array {
    $seen = [];
    $current = [];
    $out = [];
    foreach ($registrations as $reg) {
        foreach ($reg as $club) {
            if (!isset($seen[$club])) {
                $current = $reg;
                break;
            }
        }
        foreach ($reg as $club) {
            $seen[$club] = true;
        }
        $out[] = $current ?: $reg;
    }
    return $out;
}
