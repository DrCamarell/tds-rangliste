<?php
/*
 * Minimal .xlsx reader: sheet name => rows (lists of cell values, null for empty cells).
 * Uses WordPress' bundled PclZip (needs only zlib), so the PHP zip extension is not required.
 * Values: shared/inline strings as string, numbers as int or float, booleans as bool. No dates or formulas needed:
 * the legacy exports store date_time as text.
 */

defined('ABSPATH') || exit;

class TDSR_Xlsx_Error extends Exception {}

/** Read all entries of a zip file as [name => content]. */
function tdsr_zip_entries(string $path): array {
    if (!class_exists('PclZip')) {
        require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
    }
    $zip = new PclZip($path);
    $list = $zip->extract(PCLZIP_OPT_EXTRACT_AS_STRING);
    if (!is_array($list)) {
        throw new TDSR_Xlsx_Error('keine gültige ZIP/XLSX-Datei');
    }
    $out = [];
    foreach ($list as $f) {
        if (empty($f['folder']) && ($f['status'] ?? '') === 'ok') {
            $out[$f['filename']] = $f['content'];
        }
    }
    return $out;
}

function tdsr_xml(string $s): SimpleXMLElement {
    $prev = libxml_use_internal_errors(true);
    $x = simplexml_load_string($s, 'SimpleXMLElement', LIBXML_NONET);
    libxml_use_internal_errors($prev);
    if ($x === false) {
        throw new TDSR_Xlsx_Error('XML in der XLSX-Datei nicht lesbar');
    }
    return $x;
}

/** "AB12" -> 27 (0-based column index). */
function tdsr_xlsx_col(string $ref): int {
    $n = 0;
    foreach (str_split(preg_replace('/\d+/', '', strtoupper($ref))) as $ch) {
        $n = $n * 26 + (ord($ch) - 64);
    }
    return $n - 1;
}

function tdsr_xlsx_text(SimpleXMLElement $si): string {
    $ns = $si->getNamespaces(true);
    $si = $si->children($ns[''] ?? 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    if (isset($si->t)) {
        return (string) $si->t;
    }
    $s = '';
    foreach ($si->r as $r) {
        $s .= (string) $r->t;
    }
    return $s;
}

/** @return array<string, list<list<mixed>>> */
function tdsr_xlsx_read(string $path): array {
    $z = tdsr_zip_entries($path);
    if (!isset($z['xl/workbook.xml'])) {
        throw new TDSR_Xlsx_Error('keine Excel-Datei (xl/workbook.xml fehlt)');
    }
    $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    $strings = [];
    if (isset($z['xl/sharedStrings.xml'])) {
        foreach (tdsr_xml($z['xl/sharedStrings.xml'])->children($main)->si as $si) {
            $strings[] = tdsr_xlsx_text($si);
        }
    }
    $targets = [];
    if (isset($z['xl/_rels/workbook.xml.rels'])) {
        foreach (tdsr_xml($z['xl/_rels/workbook.xml.rels'])->children() as $r) {
            $t = ltrim((string) $r['Target'], '/');
            $targets[(string) $r['Id']] = str_starts_with($t, 'xl/') ? $t : 'xl/' . $t;
        }
    }
    $out = [];
    foreach (tdsr_xml($z['xl/workbook.xml'])->children($main)->sheets->sheet as $sh) {
        $name = (string) $sh->attributes()['name'];   // children(ns) would look up attributes in ns
        $rid = (string) $sh->attributes($rel)['id'];
        $file = $targets[$rid] ?? '';
        if (!isset($z[$file])) {
            throw new TDSR_Xlsx_Error("Blatt „{$name}“ fehlt in der Datei");
        }
        $rows = [];
        $data = tdsr_xml($z[$file])->children($main)->sheetData;
        foreach ($data->row as $row) {
            $ri = (int) $row->attributes()['r'] - 1;
            $vals = [];
            foreach ($row->c as $c) {
                $ca = $c->attributes();
                $t = (string) $ca['t'];
                $v = isset($c->v) ? (string) $c->v : null;
                if ($t === 's') {
                    $v = $strings[(int) $v] ?? '';
                } elseif ($t === 'inlineStr') {
                    $v = tdsr_xlsx_text($c->is);
                } elseif ($t === 'b') {
                    $v = $v === '1';
                } elseif ($t === 'str' || $t === 'e') {
                    // formula string / error: keep text
                } elseif ($v !== null && is_numeric($v)) {
                    $v = (preg_match('/^-?\d+$/', $v) ? (int) $v : (float) $v);
                }
                $col = isset($ca['r']) ? tdsr_xlsx_col((string) $ca['r']) : count($vals);
                $vals = array_pad($vals, $col, null);
                $vals[$col] = $v;
            }
            $rows = array_pad($rows, $ri, []);
            $rows[$ri] = $vals;
        }
        // trailing empty rows are dropped, as openpyxl does not report them either
        while ($rows && !array_filter(end($rows), fn($x) => $x !== null && $x !== '')) {
            array_pop($rows);
        }
        $out[$name] = $rows;
    }
    return $out;
}
