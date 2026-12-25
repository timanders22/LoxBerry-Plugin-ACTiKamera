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

/** Aufnahmen einer Kamera seit $ab: ts, bis, anlass, serie (ja/nein), datei. */
function cam_schaubild_aufnahmen($id, $ab)
{
    $tag = date('Ymd', $ab);
    $aus = array();
    foreach (array('bilder' => '/^(\d{8})_(\d{6})-\d{3}_([a-z0-9]*)\.jpg\z/i', 'clips' => '/^(\d{8})_(\d{6})_([a-z0-9]*)\z/i') as $wo => $muster) {
        $d = cam_ordner($id, $wo);
        foreach (is_dir($d) ? (array) @scandir($d) : array() as $n) {
            if (strcmp(substr((string) $n, 0, 8), $tag) < 0 || preg_match($muster, (string) $n, $m) !== 1) { continue; }
            $ts = strtotime($m[1] . 'T' . $m[2]);
            if ($ts === false || $ts < $ab) { continue; }
            $serie = $wo === 'clips';
            $aus[] = array('ts' => $ts, 'bis' => $serie ? min($ts + 120, max($ts, (int) @filemtime($d . '/' . $n))) : $ts, 'anlass' => strtolower($m[3]), 'serie' => $serie, 'datei' => $n);
        }
    }
    return $aus;
}

/** Zeiten ohne Antwort zwischen $von und $jetzt, aus den Wechseln der Erreichbarkeitspruefung. */
function cam_schaubild_ausfaelle(array $b, $takt, $von, $jetzt)
{
    $aus = array();
    $w = isset($b['wechsel']) && is_array($b['wechsel']) ? array_values($b['wechsel']) : array();
    $ende = strtotime((string) $b['geprueft']);
    $ende = $ende === false || ($takt > 0 && $jetzt - $ende <= 3 * $takt * 60) ? $jetzt : $ende;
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
    $farben = array('klingel' => 'gut', 'tuer' => 0, 'bewegung' => 1, 'alarm' => 'ernst', 'manuell' => 'grau');
    $token = (string) $c['aktionstoken'];
    $http = 'http://' . (isset($_SERVER['HTTP_HOST']) ? preg_replace('/[^A-Za-z0-9.:\[\]\-]/', '', (string) $_SERVER['HTTP_HOST']) : 'loxberry') . '/plugins/' . rawurlencode(cam_paths()['ordner']) . '/cam.php';
    $spuren = array();
    $legende = array();
    $alle = array();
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
        foreach (cam_schaubild_aufnahmen($id, strtotime('today -6 days')) as $x) {
            $x['kamera'] = $id;
            $alle[] = $x;
            $letzte = max($letzte, $x['ts']);
            if ($x['ts'] < $von || $x['ts'] >= $bis) { continue; }
            $heute++;
            $art = isset($farben[$x['anlass']]) ? $farben[$x['anlass']] : 2;
            $st[$x['serie']][] = array('von' => $x['ts'], 'bis' => $x['bis'], 'art' => $art, 'text' => isset($anlaesse[$x['anlass']]) ? $anlaesse[$x['anlass']] : $x['anlass']);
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
                'rueckmeldung' => false, 'sperre' => !$adresse ? cam_t('BILD.OHNE_ADRESSE') : ($rest > 0 ? sprintf(cam_t('BILD.G_PAUSE'), $rest) : ''),
                'http' => $token === '' ? '' : $http . '?' . $was . '=1&anlass={w}' . ($id > 1 ? '&kamera=' . $id : '') . '&token=' . rawurlencode($token));
        }
    }
    $regler[] = array('id' => 'testpush', 'befehl' => 'testpush', 'name' => cam_t('BILD.R_TESTPUSH'), 'hilfe' => cam_t('BILD.H_TESTPUSH'), 'rueckmeldung' => false, 'http' => $token === '' ? '' : $http . '?ptest=1&token=' . rawurlencode($token));

    usort($alle, function ($a, $b) { return $b['ts'] - $a['ts']; });
    $offen = trim((string) $c['stream_token']) === '';
    $www = '/plugins/' . rawurlencode(cam_paths()['ordner']) . '/cam.php?';
    $letzte = array();
    foreach (array_slice($alle, 0, 6) as $x) {
        $karte = array('name' => isset($anlaesse[$x['anlass']]) ? $anlaesse[$x['anlass']] : ($x['anlass'] !== '' ? $x['anlass'] : cam_t('BILD.ANDERER')), 'lage' => $x['anlass'] === 'klingel' ? 'an' : ($x['anlass'] === 'alarm' ? 'warn' : 'aus'),
            'text' => cam_schaubild_wann($x['ts'], $von), 'werte' => array(array(cam_t('BILD.ART'), cam_t($x['serie'] ? 'BILD.SERIE' : 'BILD.EINZELBILD'))));
        if (count($kameras) > 1) { $karte['werte'][] = array(cam_t('BILD.KAMERA'), cam_kname($x['kamera'])); }
        if ($offen && cam_archivdatei($x['serie'] ? 'serie' : 'bild', $x['datei'], 1, $x['kamera']) !== '') {
            $karte['bild'] = $www . ($x['serie'] ? 'serie=' . rawurlencode($x['datei']) . '&nr=1' : 'bild=' . rawurlencode($x['datei'])) . ($x['kamera'] > 1 ? '&kamera=' . $x['kamera'] : '');
        }
        $letzte[] = $karte;
    }
    return array('stand' => $stand, 'alt_ab' => 3 * max(1, $takt) * 60, 'hinweis' => cam_upgrade_laeuft() ? cam_t('BILD.G_AKTUALISIERUNG') : '', 'regler' => $regler, 'teile' => array(
        array('art' => 'zeitleiste', 'id' => 'tag', 'titel' => cam_t('BILD.T_TAG'), 'text' => $takt > 0 ? sprintf(cam_t('BILD.X_TAG'), $takt) : cam_t('BILD.X_TAG_OHNE'), 'von' => $von, 'bis' => $bis, 'jetzt' => $jetzt, 'spuren' => $spuren, 'legende' => $legende, 'leer' => cam_t('BILD.LEER_TAG')),
        array('art' => 'karten', 'id' => 'letzte', 'titel' => cam_t('BILD.T_LETZTE'), 'text' => cam_t($offen ? 'BILD.X_LETZTE' : 'BILD.X_LETZTE_KENNWORT'), 'karten' => $letzte, 'leer' => cam_t('BILD.LEER_LETZTE')),
        array('art' => 'karten', 'id' => 'kameras', 'titel' => cam_t('BILD.T_KAMERAS'), 'text' => cam_t('BILD.X_KAMERAS'), 'karten' => $karten, 'leer' => cam_t('BILD.OHNE_ADRESSE'))));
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
