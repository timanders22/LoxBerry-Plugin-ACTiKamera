<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('cam_config')) {
    require_once (basename(dirname(__DIR__)) === 'plugins' ? dirname(__DIR__, 3) . '/html/plugins/' . basename(__DIR__) : dirname(__DIR__) . '/html') . '/cam_lib.php';
}
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('cam_schaubild')) {

function cam_schaubild_anlaesse()
{
    return array('klingel' => cam_t('BILD.KLINGEL'), 'tuer' => cam_t('BILD.TUER'), 'bewegung' => cam_t('BILD.BEWEGUNG'), 'alarm' => cam_t('BILD.ALARM'), 'manuell' => cam_t('BILD.MANUELL'));
}

/** Farbplatz je Anlass: derselbe in Zeitleiste, Balken und in den Schildern im Reiter Aufnahmen. */
function cam_schaubild_farbe($anlass)
{
    $f = array('tuer' => 0, 'bewegung' => 1, 'klingel' => 3, 'alarm' => 4, 'manuell' => 5);
    return isset($f[$anlass]) ? $f[$anlass] : 2;
}

function cam_schaubild_anlass($anlass)
{
    $a = cam_schaubild_anlaesse();
    return isset($a[$anlass]) ? $a[$anlass] : ($anlass !== '' ? $anlass : cam_t('BILD.ANDERER'));
}

function cam_schaubild_woche(array $alle, $jetzt)
{
    $namen = array(0 => cam_t('BILD.TUER'), 1 => cam_t('BILD.BEWEGUNG'), 2 => cam_t('BILD.ANDERER'), 3 => cam_t('BILD.KLINGEL'), 4 => cam_t('BILD.ALARM'), 5 => cam_t('BILD.MANUELL'));
    $wt = explode(',', cam_t('SCHAUBILD.WOCHENTAGE'));
    $tage = array();
    for ($i = 6; $i >= 0; $i--) { $tage[date('Ymd', strtotime('today -' . $i . ' days', $jetzt))] = array_fill(0, 6, 0); }
    $legende = array();
    foreach ($alle as $x) {
        $tag = date('Ymd', $x['ts']);
        if (!isset($tage[$tag])) { continue; }
        $f = cam_schaubild_farbe($x['anlass']);
        $tage[$tag][$f]++;
        $legende[$f] = $namen[$f];
    }
    ksort($legende);
    $balken = array();
    foreach ($tage as $tag => $zahl) {
        $ts = strtotime($tag . 'T120000');
        $teile = array();
        foreach ($zahl as $f => $n) { $teile[] = array($namen[$f], $n); }
        while ($teile && $teile[count($teile) - 1][1] === 0) { array_pop($teile); }
        $w = (int) date('w', $ts);
        $balken[] = array('name' => isset($wt[$w]) ? $wt[$w] : date('D', $ts), 'text' => (isset($wt[$w]) ? $wt[$w] : date('D', $ts)) . ' ' . date('d.m.', $ts), 'wert' => array_sum($zahl), 'teile' => $teile, 'jetzt' => date('Ymd', $jetzt) === (string) $tag);
    }
    return array('art' => 'balken', 'id' => 'woche', 'titel' => cam_t('BILD.T_WOCHE'), 'text' => cam_t('BILD.X_WOCHE'), 'einheit' => '', 'min' => 0, 'balken' => $balken, 'legende' => $legende, 'leer' => cam_t('BILD.LEER_LETZTE'));
}

function cam_schaubild_ringe(array $c, array $index)
{
    $ringe = array();
    $bytes = array_sum(array_column($index, 'bytes'));
    $dateien = 0;
    $serien = 0;
    $voll = array(0, '');
    $mehrere = count($index) > 1;
    foreach ($index as $id => $x) {
        $dateien += $x['zahl']['dateien'];
        $serien += $x['zahl']['clips'];
        foreach (array('bilder' => 'BILD.BILDER', 'timelapse' => 'BILD.ZEITRAFFER') as $wo => $n) {
            if ($x['zahl'][$wo] >= $voll[0]) { $voll = array($x['zahl'][$wo], cam_t($n) . ($mehrere ? ' ' . cam_kname($id) : '')); }
        }
    }
    if ($serien > $voll[0]) { $voll = array($serien, cam_t('BILD.SERIEN')); }
    $mb = (int) $c['keep_mb'];
    if ($mb > 0) {
        $p = round(100 * $bytes / ($mb * 1048576));
        $ringe[] = array('name' => cam_t('BILD.RING_GROESSE'), 'wert' => $p, 'einheit' => '%', 'art' => $p >= 95 ? 'schlecht' : ($p >= 80 ? 'warn' : 'gut'),
            'unter' => sprintf(cam_t('BILD.RING_MB'), (int) ceil($bytes / 1048576), $mb) . ($p >= 95 ? '. ' . cam_t('BILD.RING_WEICHT') : ''));
    }
    $max = (int) $c['keep_max'];
    if ($max > 0) {
        $ringe[] = array('name' => cam_t('BILD.RING_ANZAHL'), 'wert' => round(100 * $voll[0] / $max), 'einheit' => '%', 'unter' => sprintf(cam_t('BILD.RING_VON'), $voll[1], $voll[0], $max) . ($voll[0] >= $max ? '. ' . cam_t('BILD.RING_WEICHT') : ''));
    }
    foreach (array_keys($index) as $id) {
        $v = cam_verfuegbarkeit_48h($id);
        if ($v === null) { continue; }
        $ringe[] = array('name' => cam_t('BILD.RING_ERREICHBAR') . ($mehrere ? ' ' . cam_kname($id) : ''), 'wert' => $v['prozent'], 'einheit' => '%', 'stellen' => $v['prozent'] < 100 ? 1 : 0,
            'art' => $v['prozent'] >= 99 ? 'gut' : ($v['prozent'] >= 95 ? 'warn' : 'schlecht'), 'unter' => sprintf(cam_t('BILD.RING_STUNDEN'), $v['stunden']));
    }
    return array('art' => 'ring', 'id' => 'archiv', 'titel' => cam_t('BILD.T_ARCHIV'), 'text' => sprintf(cam_t('BILD.X_ARCHIV'), (int) ceil($bytes / 1048576), $dateien) . ($mb > 0 || $max > 0 ? '' : ' ' . cam_t('BILD.X_ARCHIV_OHNE')), 'ringe' => $ringe, 'leer' => cam_t('BILD.LEER_ARCHIV'));
}

/** Zeiten ohne Antwort zwischen $von und $jetzt, aus den Wechseln der Erreichbarkeitspruefung. */
function cam_schaubild_ausfaelle(array $b, $takt, $von, $jetzt)
{
    $aus = array();
    $w = isset($b['wechsel']) && is_array($b['wechsel']) ? array_values($b['wechsel']) : array();
    $ende = strtotime((string) $b['geprueft']);
    $ende = $ende === false || ($takt > 0 && abs($jetzt - $ende) <= 3 * $takt * 60) ? $jetzt : $ende;
    foreach ($w as $i => $x) {
        if (!is_array($x) || count($x) !== 2 || (int) $x[1] !== 0) { continue; }
        $bis = isset($w[$i + 1][0]) ? (int) $w[$i + 1][0] : $ende;
        if ($bis > $von) { $aus[] = array('von' => max($von, (int) $x[0]), 'bis' => min($jetzt, $bis), 'art' => 'schlecht', 'text' => ''); }
    }
    return $aus;
}

function cam_schaubild_wann($ts, $heute) { return $ts >= $heute ? sprintf(cam_t('BILD.UM'), date('H:i', $ts)) : date('d.m. H:i', $ts); }

function cam_schaubild()
{
    $c = cam_config();
    $kameras = cam_kameras();
    $von = strtotime('today');
    $bis = strtotime('tomorrow');
    $jetzt = time();
    $takt = max(0, (int) $c['pruef_minuten']);
    $anlaesse = cam_schaubild_anlaesse();
    $token = (string) $c['aktionstoken'];
    $http = 'http://' . cam_host() . '/plugins/' . rawurlencode(cam_paths()['ordner']) . '/cam.php';
    $spuren = array();
    $legende = array();
    $alle = array();
    $index = array();
    $karten = array();
    $regler = array();
    $stand = null;
    foreach ($kameras as $id) {
        $name = cam_kname($id);
        $k = cam_kcfg($id);
        $adresse = trim((string) $k['host']) !== '';
        $b = cam_betrieb($id);
        $geprueft = strtotime((string) $b['geprueft']);
        $lauf = cam_erreichbar_gealtert($b, $takt);
        $st = array(false => array(), true => array());
        $heute = 0;
        $letzte = 0;
        $index[$id] = cam_schaubild_index($id);
        foreach ($index[$id]['liste'] as $x) {
            $x['kamera'] = $id;
            $alle[] = $x;
            $letzte = max($letzte, $x['ts']);
            if ($x['ts'] < $von || $x['ts'] >= $bis) { continue; }
            $heute++;
            $art = cam_schaubild_farbe($x['anlass']);
            $st[$x['serie']][] = array('von' => $x['ts'], 'bis' => $x['bis'], 'art' => $art, 'text' => cam_schaubild_anlass($x['anlass']));
            $legende[$art] = isset($anlaesse[$x['anlass']]) ? $anlaesse[$x['anlass']] : cam_t('BILD.ANDERER');
        }
        $aus = cam_schaubild_ausfaelle($b, $takt, $von, $jetzt);
        $unter = count($kameras) > 1 ? $name : '';
        if ($adresse || $st[false]) { $spuren[] = array('name' => cam_t('BILD.BILDER'), 'unter' => $unter, 'strecken' => $st[false]); }
        if ($st[true]) { $spuren[] = array('name' => cam_t('BILD.SERIEN'), 'unter' => $unter, 'strecken' => $st[true]); }
        if ($aus) { $spuren[] = array('name' => cam_t('BILD.AUSFALL'), 'unter' => $unter, 'strecken' => $aus); $legende['schlecht'] = cam_t('BILD.AUSFALL'); }

        $karte = array('name' => $name, 'lage' => 'aus', 'text' => cam_t('BILD.OHNE_ADRESSE'), 'werte' => array(), 'regler' => array('foto_' . $id, 'clip_' . $id));
        if ($adresse) {
            $karte['lage'] = $lauf[0] === 1 ? 'an' : ($lauf[0] === 0 ? 'fehler' : 'aus');
            $karte['text'] = cam_t($takt === 0 ? 'BILD.PRUEFUNG_AUS' : ($lauf[1] ? 'BILD.PRUEFUNG_ALT' : ($lauf[0] === 1 ? 'BILD.ANTWORTET' : ($lauf[0] === 0 ? 'BILD.AUSFALL' : 'BILD.UNGEPRUEFT'))));
            if ($takt > 0 && $geprueft !== false) { $karte['werte'][] = array(cam_t('BILD.GEPRUEFT'), cam_schaubild_wann($geprueft, $von)); $stand = max((int) $stand, $geprueft); }
        }
        $karte['werte'][] = array(cam_t('BILD.HEUTE'), $heute);
        $karte['werte'][] = array(cam_t('BILD.LETZTE'), $letzte > 0 ? cam_schaubild_wann($letzte, $von) : '–');
        $karten[] = $karte;

        $rest = cam_pause_rest($id);
        foreach (array('foto' => 'BILD.R_FOTO', 'clip' => 'BILD.R_CLIP') as $was => $n) {
            $regler[] = array('id' => $was . '_' . $id, 'befehl' => $was . '/{kamera}', 'teile' => array('kamera' => $id), 'name' => cam_t($n), 'art' => 'auswahl', 'werte' => $anlaesse,
                'rueckmeldung' => false, 'sperre' => !cam_hat_quelle($id) ? cam_t('BILD.OHNE_ADRESSE') : ($rest > 0 ? sprintf(cam_t('BILD.G_PAUSE'), $rest) : ''),
                'http' => $token === '' ? '' : $http . '?' . $was . '=1&anlass={w}' . ($id > 1 ? '&kamera=' . $id : '') . '&token=' . rawurlencode($token));
        }
    }
    $regler[] = array('id' => 'testpush', 'befehl' => 'testpush', 'name' => cam_t('BILD.R_TESTPUSH'), 'hilfe' => cam_t('BILD.H_TESTPUSH'), 'rueckmeldung' => false, 'http' => $token === '' ? '' : $http . '?ptest=1&token=' . rawurlencode($token));

    usort($alle, function ($a, $b) { return $b['ts'] - $a['ts']; });
    $letzte = array();
    foreach (array_slice($alle, 0, 6) as $x) {
        $karte = array('name' => cam_schaubild_anlass($x['anlass']), 'lage' => 'aus',
            'text' => cam_schaubild_wann($x['ts'], $von), 'werte' => array(array(cam_t('BILD.ART'), cam_t($x['serie'] ? 'BILD.SERIE' : 'BILD.EINZELBILD'))));
        if (count($kameras) > 1) { $karte['werte'][] = array(cam_t('BILD.KAMERA'), cam_kname($x['kamera'])); }
        if (cam_archivdatei($x['serie'] ? 'serie' : 'bild', $x['datei'], 1, $x['kamera']) !== '') {
            $karte['bild'] = 'index.php?medien=' . ($x['serie'] ? 'serie&nr=1' : 'bild') . '&name=' . rawurlencode($x['datei']) . '&kamera=' . $x['kamera'];
        }
        $letzte[] = $karte;
    }
    return array('stand' => $stand, 'alt_ab' => 3 * max(1, $takt) * 60, 'hinweis' => cam_upgrade_laeuft() ? cam_t('BILD.G_AKTUALISIERUNG') : '', 'regler' => $regler, 'teile' => array(
        array('art' => 'zeitleiste', 'id' => 'tag', 'titel' => cam_t('BILD.T_TAG'), 'text' => $takt > 0 ? sprintf(cam_t('BILD.X_TAG'), $takt) : cam_t('BILD.X_TAG_OHNE'), 'von' => $von, 'bis' => $bis, 'jetzt' => $jetzt, 'spuren' => $spuren, 'legende' => $legende, 'leer' => cam_t('BILD.LEER_TAG')),
        cam_schaubild_woche($alle, $jetzt),
        array('art' => 'karten', 'id' => 'letzte', 'titel' => cam_t('BILD.T_LETZTE'), 'text' => cam_t('BILD.X_LETZTE'), 'karten' => $letzte, 'leer' => cam_t('BILD.LEER_LETZTE')),
        array('art' => 'karten', 'id' => 'kameras', 'titel' => cam_t('BILD.T_KAMERAS'), 'text' => cam_t('BILD.X_KAMERAS'), 'karten' => $karten, 'leer' => cam_t('BILD.OHNE_ADRESSE')),
        cam_schaubild_ringe($c, $index)));
}

function cam_schaubild_grund($g)
{
    if ($g === '') { return ''; }
    if (preg_match('/^Mindestpause, noch (\d+) s\z/', $g, $m) === 1) { return sprintf(cam_t('BILD.G_PAUSE'), (int) $m[1]); }
    $t = array('Bildserie laeuft' => 'BILD.G_LAEUFT', 'Start fehlgeschlagen' => 'BILD.G_START', 'cam_cron.php nicht gefunden' => 'BILD.G_START', 'Merker nicht geschrieben' => 'BILD.G_MERKER');
    if (isset($t[$g])) { return cam_t($t[$g]); }
    return preg_match('/^Kamera \d+ nicht eingerichtet\z/', $g) === 1 ? cam_t('BILD.OHNE_ADRESSE') : sprintf(cam_t('BILD.G_SONST'), $g);
}

function cam_schaubild_linie()
{
    static $L = null;
    if ($L !== null) { return $L; }
    $L = array(
        't' => 'cam_t',
        'titel' => 'ACTi Kamera',
        'bild' => 'cam_schaubild',
        'cfg' => 'cam_config',
        'speichern' => function ($block) {
            $c = cam_config();
            $c['schaubild'] = $block;
            return cam_config_save($c) ? true : cam_t('TEXT.M_NICHT_GESPEICHERT');
        },
        'befehle' => function () {
            $z = require dirname(cam_cron_pfad()) . '/befehle_zuordnung.php';
            foreach (array('foto', 'clip') as $was) {
                $z['befehle'][$was . '/{kamera}']['werte'] = array_values(array_unique(array_merge(array('manuell'), $z['befehle'][$was . '/{kamera}']['werte'])));
                $z['befehle'][$was . '/{kamera}']['tun'] = function ($w, $t) use ($was) {
                    $r = cam_aufnahme_starten($was, (int) $t['kamera'], $w, 'schaubild');
                    return array($r['ok'], cam_schaubild_grund($r['grund']));
                };
            }
            $z['befehle']['testpush']['tun'] = function () {
                $r = cam_testpush('schaubild');
                return array($r['ok'], cam_schaubild_grund($r['grund']));
            };
            return $z;
        },
        'sperre' => function () { return cam_upgrade_laeuft() ? cam_t('BILD.G_AKTUALISIERUNG') : ''; },
    );
    return $L;
}

}
return cam_schaubild_linie();
