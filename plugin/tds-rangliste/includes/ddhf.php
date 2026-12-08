<?php
/*
 * DDHF export (port of export_ddhf.py): results of one event in the submission template of the DDHF league manager.
 * One sheet per league tournament. The DDHF import checks the header of row 1 exactly and reads column A for the
 * placement; rows without a name (the title line) are skipped. Placement is a number from tdsr_placings with the
 * losers of a knockout round ordered by pool rank (never "Pools", PO 2026-12-07); the stage reached is an info column.
 * The xlsx is written by a minimal writer (stored zip, inline strings), no PHP extension needed.
 */

defined('ABSPATH') || exit;

const TDSR_DDHF_HEADER = ['Platzierung', 'Name', 'Gruppe', 'Verband', 'RL-Gender', 'Turnierzone', 'Turniergröße'];
const TDSR_DDHF_ANONYMOUS = 'Anonymer Fechter';
const TDSR_DDHF_ROUNDS = ['Final' => 'Finale', '3rd Place Match' => 'Spiel um Platz 3', 'Semi Final' => 'Halbfinale',
    'Quarter Final' => 'Viertelfinale', 'Eighth Final' => 'Achtelfinale', 'Sixteenth Final' => 'Sechzehntelfinale',
    'champions' => 'Champions-Pool', 'pool' => 'Vorrunde', 'withdrawn' => 'Qualifiziert, nicht weiter angetreten', '' => 'Pool'];

function tdsr_ddhf_format_text(array $form): string {
    $parts = [];
    $n = count($form['phasen']);
    foreach ($form['phasen'] as $i => $phase) {
        $name = $i ? 'Champions-Pool' : ($n > 1 || $form['ko'] ? 'Vorrunde' : 'Pool');
        $parts[] = $name . ' (' . (count($phase['pools']) > 1 ? 'Pools ' : '') . implode(', ', $phase['pools']) . ')';
    }
    foreach ($form['ko'] as $k) {
        $parts[] = TDSR_DDHF_ROUNDS[$k['runde']] ?? $k['runde'];
    }
    return implode(' → ', $parts);
}

function tdsr_ddhf_rows(array $t): array {
    $division = str_ends_with($t['turnier'], '_damen') ? 'Damen+' : 'Offen';
    $title = sprintf('"%s %s" "%s" "%s" "%s"', $t['titel'], explode(' ', $t['label'])[0], $division, substr($t['datum'], 0, 4),
        tdsr_ddhf_format_text($t['format']));
    $rows = [array_merge(TDSR_DDHF_HEADER, ['Erreichte Runde (Info)']), [$title]];
    foreach ($t['rows'] as $r) {
        $rows[] = [(string) $r['rang'], $r['anonym'] ? TDSR_DDHF_ANONYMOUS : $r['name'], $r['verein'], '', $division, '',
            (string) $t['feld'], TDSR_DDHF_ROUNDS[$r['stufe']] ?? $r['stufe']];
    }
    return $rows;
}

/** League tournaments of one event (tref "server/id"), sorted by label. */
function tdsr_ddhf_tournaments(string $tref): array {
    $ts = array_values(array_filter(get_option('tdsr_placings', []) ?: [],
        fn($t) => $t['event'] === $tref && isset(TDSR_LABELS[$t['turnier']])));
    usort($ts, fn($a, $b) => strcmp($a['label'], $b['label']));
    return $ts;
}

// ------------------------------------------------------------------ minimal xlsx writer

function tdsr_zip(array $files): string {
    $data = '';
    $dir = '';
    foreach ($files as $name => $content) {
        $crc = crc32($content);
        $len = strlen($content);
        $head = pack('vvvvvVVVvv', 20, 0x0800, 0, 0, 0x21, $crc, $len, $len, strlen($name), 0);   // stored, UTF-8 names
        $dir .= pack('V', 0x02014b50) . pack('v', 20) . $head . pack('vvvVV', 0, 0, 0, 0, strlen($data)) . $name;
        $data .= pack('V', 0x04034b50) . $head . $name . $content;
    }
    return $data . $dir . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($dir), strlen($data), 0);
}

/** sheets: [name => rows (lists of strings)]; widths: column widths. All cells are text (never formulas). */
function tdsr_xlsx_write(array $sheets, array $widths = []): string {
    $x = fn($s) => htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
    $files = [];
    $types = '';
    $wb = '';
    $rels = '';
    $i = 0;
    foreach ($sheets as $name => $rows) {
        $i++;
        $cols = '';
        foreach ($widths as $c => $w) {
            $cols .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $w . '" customWidth="1"/>';
        }
        $body = '';
        foreach ($rows as $ri => $row) {
            $body .= '<row r="' . ($ri + 1) . '">';
            foreach ($row as $ci => $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                $body .= '<c r="' . chr(65 + $ci) . ($ri + 1) . '" t="inlineStr"><is><t xml:space="preserve">' . $x($v) . '</t></is></c>';
            }
            $body .= '</row>';
        }
        $files["xl/worksheets/sheet$i.xml"] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n<worksheet $ns>"
            . ($cols ? "<cols>$cols</cols>" : '') . "<sheetData>$body</sheetData></worksheet>";
        $types .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $wb .= '<sheet name="' . $x(mb_substr((string) $name, 0, 31)) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
        $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
    }
    $rels .= '<Relationship Id="rId' . ($i + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
    $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    return tdsr_zip([
        '[Content_Types].xml' => $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $types . '</Types>',
        '_rels/.rels' => $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => $head . "<workbook $ns><sheets>$wb</sheets></workbook>",
        'xl/_rels/workbook.xml.rels' => $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>',
        'xl/styles.xml' => $head . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
    ] + $files);
}

// ------------------------------------------------------------------ download

add_action('admin_post_tdsr_ddhf', function () {
    $id = (int) ($_GET['id'] ?? 0);
    tdsr_check('tdsr_ddhf_' . $id);
    $e = tdsr_event($id);
    $ts = $e ? tdsr_ddhf_tournaments(tdsr_tref($e)) : [];
    if (!$ts) {
        tdsr_redirect('tdsr-event', ['id' => $id], [['error', 'Keine Liga-Turniere für dieses Event berechnet.']]);
    }
    $sheets = [];
    foreach ($ts as $t) {
        $sheets[mb_substr($t['label'], 0, 31)] = tdsr_ddhf_rows($t);
    }
    $xlsx = tdsr_xlsx_write($sheets, [12, 28, 34, 10, 10, 12, 13, 26]);
    $file = preg_replace('/[\\\\\/:*?"<>|]/', '_', $ts[0]['titel']) . '.xlsx';
    nocache_headers();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($file));
    header('Content-Length: ' . strlen($xlsx));
    echo $xlsx;
    exit;
});
