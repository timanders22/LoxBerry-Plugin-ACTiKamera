<?php
require_once __DIR__ . '/sprachausgabe.php';     // Stamm, fuer die Vorgaben der Sprachansagen schon beim ersten Lesen der Konfiguration
require_once __DIR__ . '/meldung.php';     // Statusmeldungen an SignalBot (seit 1.9.48)
require_once __DIR__ . '/sicherung.php';         // gemeinsames Sicherungsmodul (seit 1.9.42)
require_once __DIR__ . '/schaubild.php';
require_once __DIR__ . '/haus_bereiche.php';     // gemeinsame Bereiche unter haus/ (seit 1.9.48, Regeln/07)
require_once __DIR__ . '/gesund.php';
/**
 * ACTi Kamera - gemeinsame Bibliothek
 *
 * Holt Schnappschuesse und kurze Videoclips von ACTi-Netzwerkkameras
 * (E-Serie und alle Modelle mit der klassischen CGI-API) und stellt sie
 * Loxone bereit - OHNE dass Benutzername und Passwort in der Loxone-
 * Projektdatei stehen muessen. Die Zugangsdaten liegen ausschliesslich
 * hier in der Plugin-Konfiguration (Datei nur fuer den Besitzer lesbar).
 *
 * Kompatibel mit PHP 7.4 und PHP 8.x (LoxBerry 3.x/4.x).
 *
 * WICHTIG: LBWeb::lbheader() setzt SDK-Globals - deshalb tragen alle
 * Variablen dieses Plugins das Praefix ac_ bzw. die Funktionen cam_.
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
date_default_timezone_set('Europe/Berlin');


/* Den LoxBerry-Wurzelordner ohne festen Systempfad bestimmen.
 *
 * Vom eigenen Ablageort aufwaerts, bis ein Verzeichnis gefunden ist, das
 * config/plugins, data/plugins UND config/system/general.json enthaelt
 * (Regeln/06). Rueckgabe '' heisst "keine Wurzel".
 *
 * Bis 1.9.21 genuegten config/plugins und webfrontend - beide hinterlaesst
 * jeder Pruefstand. Die Bibliothek, abgelegt wie installiert in einem
 * fremden Baum ohne general.json, nahm diesen Baum als Wurzel, und die
 * Oberflaeche schrieb dort ihre Konfiguration (in WSL gemessen,
 * Pruefung-ACTiKamera-1.9.22, Faelle W8 und W10). Die Suche hiess bis
 * 1.9.21 anders und stand ein zweites Mal in htmlauth/index.php; weil diese
 * Datei sie zuerst definierte, galt dort deren Fassung.
 */
function cam_wurzel_suchen()
{
    $v = __DIR__;
    for ($i = 0; $i < 8 && $v !== '' && $v !== dirname($v); $i++) {
        if (is_dir($v . '/config/plugins') && is_dir($v . '/data/plugins')
            && is_file($v . '/config/system/general.json')) {
            return $v;
        }
        $v = dirname($v);
    }
    return '';
}

/**
 * Die Wurzel: erst LBHOMEDIR, dann die Suche - und danach nichts mehr.
 *
 * Ein gesetztes LBHOMEDIR gilt mit config/plugins UND data/plugins darunter;
 * general.json wird dort nicht verlangt, damit die Attrappen der Pruefkette
 * (Werkzeuge/lb) weiter tragen. Bis 1.9.21 fiel cam_t() danach noch auf
 * den festen Heimpfad des Geraets zurueck. Bauart bw_lbhome() aus
 * Beschattungswaechter 0.9.21, dort aus tb_lbhome() (Spotpreis-Tibber 0.9.19).
 */
function cam_lbhome()
{
    $h = getenv('LBHOMEDIR');
    if (is_string($h) && $h !== '' && is_dir($h . '/config/plugins') && is_dir($h . '/data/plugins')) {
        return rtrim($h, '/');
    }
    return cam_wurzel_suchen();
}

/* ==================================================================
 * Mehrere Kameras
 *
 * Durchnummerierte Einzelschluessel nach der Hausform: Kamera 1 behaelt die
 * alten Schluessel- und Dateinamen (host, bilder/, Feld OK), Kamera 2 traegt
 * ueberall die 2 (host2, bilder2/, Feld OK2). Wer eine zweite Kamera
 * ergaenzt, muss an der ersten in Loxone nichts anfassen.
 * ================================================================== */

/** Wie viele Kameras das Plugin fuehren kann. */
define('CAM_MAX', 4);
define('CAM_ZEITRAFFER_VERSUCHE', 6);

/** Sekunden auf einer Uhr, die beim Stellen der Systemzeit nicht springt: fuer jede Frist innerhalb eines Laufs. */
function cam_uhr()
{
    return hrtime(true) / 1e9;
}

/** PHP fuer abgekoppelte Laeufe. Unter php-fpm oder mod_php nennt PHP_BINARY nicht das Kommandozeilenprogramm. */
function cam_php_cli()
{
    $b = defined('PHP_BINARY') ? (string) PHP_BINARY : '';
    return $b !== '' && is_executable($b) && preg_match('/^php[0-9.]*(\.exe)?\z/i', basename($b)) === 1 ? $b : 'php';
}

/**
 * Die Schluessel, die es JE KAMERA gibt, mit ihren Vorgabewerten.
 * Eine Quelle fuer die Vorgaben in cam_config(), fuer cam_kcfg() und fuer die
 * Oberflaeche - drei Listen liefen sonst frueher oder spaeter auseinander.
 */
function cam_kamerafelder()
{
    return array(
        'name' => '',                // Anzeigename, z. B. Haustuer
        'ausloeser_token' => '',     // kurzes Token fuer e.php (Kamera loest selbst aus)
        'host' => '',                // IP oder Hostname der Kamera
        'user' => '',
        'pass' => '',
        'channel' => 1,              // Kanal (bei Einzelkameras immer 1)
        'resolution' => '',          // z. B. N1280x720 - leer = Kameraeinstellung
        'snapcmd' => 'SNAPSHOT=N1920x1080,100&DUMMY=n',
        'snapurl' => '',             // komplette funktionierende URL (hat Vorrang)
        'auth' => 'auto',            // auto | url | basic | digest
        'timeout' => 8,              // Sekunden fuer einen Bildabruf
        'mjpeg_url' => '',           // leer = /cgi-bin/cmd/system?GET_STREAM
        'rtsp_url' => '',            // leer = ueber die System-Schnittstelle erfragen
        'rtsp_port' => 7070,
        'rtsp_stream' => 2,          // 1 = Hauptstrom, 2 = Nebenstrom
        'rtsp_quality' => 5,         // 2 (fein) bis 15 (grob)
    );
}

/** Das Suffix einer Kamera. Kamera 1 traegt keines - das ist die Hausform. */
function cam_sx($id)
{
    $i = (int) $id;
    return ($i <= 1) ? '' : (string) $i;
}

/**
 * Die Kennziffern der eingerichteten Kameras.
 *
 * Kamera 1 ist immer dabei, auch ohne Adresse - sonst haette eine frische
 * Anlage ueberhaupt keine Felder, und in Loxone stuende gar nichts.
 * Die uebrigen zaehlen mit, sobald eine Adresse eingetragen ist. Damit gibt
 * es KEINE zweite Zahl, die jemand mitpflegen muesste.
 */
function cam_kameras()
{
    $cfg = cam_config();
    $ids = array(1);
    for ($i = 2; $i <= CAM_MAX; $i++) {
        if (trim((string) (isset($cfg['host' . $i]) ? $cfg['host' . $i] : '')) !== '') {
            $ids[] = $i;
        }
    }
    return $ids;
}

/** Ist fuer die Kamera eine Adresse eingetragen, von der ein Bild kommen kann? */
function cam_hat_quelle($id, array $felder = array('host', 'snapurl'))
{
    $k = cam_kcfg($id);
    foreach ($felder as $f) { if (trim((string) $k[$f]) !== '') { return true; } }
    return false;
}

/**
 * Die Konfiguration AUS SICHT EINER KAMERA.
 *
 * Fuer Kamera 2 erscheint host2 hier als host, pass2 als pass und so fort.
 * Dadurch bleibt das Innere aller kamerabezogenen Funktionen unveraendert -
 * 86 Fundstellen, die sonst einzeln haetten angefasst werden muessen, und
 * jede davon eine Gelegenheit, eine zu vergessen.
 */
function cam_kcfg($id = 1)
{
    $cfg = cam_config();
    $sx = cam_sx($id);
    if ($sx === '') {
        return $cfg;
    }
    foreach (cam_kamerafelder() as $k => $vorgabe) {
        $cfg[$k] = array_key_exists($k . $sx, $cfg) ? $cfg[$k . $sx] : $vorgabe;
    }
    return $cfg;
}

/** Der Anzeigename einer Kamera - oder eine Ersatzbezeichnung. */
function cam_kname($id)
{
    $cfg = cam_kcfg($id);
    $n = trim((string) $cfg['name']);
    return $n !== '' ? $n : sprintf(cam_t('TEXT.KAMERA_NR'), (int) $id);
}

/**
 * Der Ablageordner einer Kamera: bilder, clips, timelapse.
 * Kamera 1 behaelt die Namen ohne Nummer.
 */
function cam_ordner($id, $art)
{
    return cam_datadir() . '/' . $art . cam_sx($id);
}

/** Dasselbe fuer die schreibenden Wege: legt den Ordner an, wenn er fehlt. */
function cam_ordner_anlegen($id, $art)
{
    $d = cam_ordner($id, $art);
    if (!is_dir($d)) {
        @mkdir($d, 0775, true);
    }
    return $d;
}

/** Die Zustandsdatei je Kamera (letztes Bild, Betrieb). */
function cam_kdatei($id, $name, $endung)
{
    return cam_datadir() . '/' . $name . cam_sx($id) . '.' . $endung;
}

/**
 * Wo das jeweils letzte Bild liegt.
 *
 * Bis 1.9.18 gab es davon nur EINE Ablage: den unangemeldeten Webordner. Das
 * hatte zwei Folgen. Erstens war das aktuelle Bild der Haustuer fuer jedes
 * Geraet im Heimnetz abrufbar, auch bei gesetztem Stromkennwort (am
 * 06.09.2026 am Geraet gemessen: HTTP 200, 704 137 Byte). Zweitens raeumt der
 * Installer webfrontend/ bei jedem Update ab - die Datei war danach fort,
 * waehrend letztesbild.json weiter ein Bild behauptete.
 *
 * Seit 1.9.19 ist das Archiv die massgebliche Ablage; es liegt neben dem
 * Datenordner und ueberlebt das Update. Die feste Adresse im Webordner wird
 * zusaetzlich bedient, solange bild_fest auf 1 steht - das ist die Vorgabe,
 * an ihr haengen Kamera-Kacheln und Webseiten-Bausteine.
 */
function cam_letztesbild_archiv($id)
{
    return cam_kdatei($id, 'letztesbild', 'jpg');
}

function cam_letztesbild_web($id)
{
    $p = cam_paths();
    return $p['web'] . '/letztesbild' . cam_sx($id) . '.jpg';
}

/** Anschluss des Webservers fuer http. Ueber https traegt SERVER_PORT den falschen. */
function cam_webport()
{
    $w = cam_paths()['lbhome'];
    $d = $w !== '' ? json_decode((string) @file_get_contents($w . '/config/system/general.json'), true) : null;
    $n = isset($d['Webserver']['Port']) ? (int) $d['Webserver']['Port'] : 0;
    if ($n < 1 && !cam_ueber_https() && isset($_SERVER['SERVER_PORT'])) { $n = (int) $_SERVER['SERVER_PORT']; }
    return $n > 0 && $n < 65536 ? $n : 80;
}

function cam_ueber_https()
{
    return !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
}

/** Name des LoxBerry in http-Adressen: wie im Browser eingegeben; ohne Webserver (MQTT, Minutentakt) die eigene IP-Adresse. */
function cam_host()
{
    $h = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) ? preg_replace('/[^A-Za-z0-9.:\[\]\-]/', '', $_SERVER['HTTP_HOST']) : '';
    if ($h !== '' && !cam_ueber_https()) { return $h; }
    if ($h !== '') {
        $h = preg_replace('/:\d+\z/', '', $h);
    } else {
        $s = @stream_socket_client('udp://192.0.2.1:9', $nr, $text, 1);     // verbindet nur, sendet nichts
        $h = $s ? preg_replace('/:\d+\z/', '', (string) stream_socket_get_name($s, false)) : '';
        if ($s) { fclose($s); }
        if ($h === '' || strpos($h, '127.') === 0 || $h === '0.0.0.0') { $h = 'loxberry'; }
    }
    return cam_webport() === 80 ? $h : $h . ':' . cam_webport();
}

/**
 * Die feste Adresse des letzten Bildes - EINE Quelle fuer Oberflaeche,
 * Webhook und Anleitung.
 *
 * Leer, wenn die feste Adresse abgeschaltet ist: eine Adresse zu verschicken,
 * hinter der 404 steht, ist schlechter als gar keine.
 */
function cam_bildurl($id = 1, $host = null)
{
    $cfg = cam_config();
    if (empty($cfg['bild_fest'])) {
        return '';
    }
    if ($host === null) {
        $host = cam_host();
    }
    /* Der Ordnername kommt aus cam_paths() (A8, seit 1.9.32) - eine Stelle
       fuer Pfade und Adressen. Bis 1.9.31 stand hier LBPPLUGINDIR oder der
       Name des eigenen Ordners; im Archiv war das "html". */
    $ordner = cam_paths()['ordner'];
    return 'http://' . $host . '/plugins/' . $ordner
         . '/letztesbild' . cam_sx($id) . '.jpg';
}

/** Rueckgabe: true, wenn wenigstens eine Ablage geschrieben wurde. */
function cam_letztesbild_ablegen($id, $body)
{
    $ok = cam_schreibe_unteilbar(cam_letztesbild_archiv($id), $body);
    $cfg = cam_config();
    $web = cam_letztesbild_web($id);
    if (!empty($cfg['bild_fest'])) {
        return cam_schreibe_unteilbar($web, $body) || $ok;
    }
    /* Abgeschaltet: eine stehengebliebene Datei aus frueheren Laeufen waere
       sonst fuer immer unter der offenen Adresse abrufbar. Einmal melden,
       nicht bei jeder Aufnahme. */
    if (is_file($web) && @unlink($web)) {
        cam_log('Feste Bildadresse ist abgeschaltet - ' . basename($web) . ' entfernt');
    }
    return $ok;
}

/**
 * Die Pfade des Plugins.
 *
 * ARCHIVMODUS. Die Pfade DER ANLAGE gelten nur, wenn diese Bibliothek dort
 * installiert liegt (<Wurzel>/webfrontend/html/plugins/<ordner>, physisch
 * verglichen) oder der Aufrufer Wurzel UND Ordner ausdruecklich nennt
 * ($LBHOMEDIR und $LBPPLUGINDIR - so arbeiten die Pruefwerkzeuge mit ihrer
 * Attrappe, und so ruft uninstall/uninstall bin/cam_cron.php). Sonst ist das
 * ein ausgepacktes Archiv oder ein Pruefordner, und alles bleibt in dessen
 * eigenem Ordner.
 *
 * Bis 1.9.21 nahm ein Archiv $LBHOMEDIR (am Geraet steht es in
 * /etc/environment) oder die gefundene Wurzel: bin/cam_cron.php aus einem
 * Archiv schrieb den Herzschlag der Anlage und sendete deren MQTT-Werte,
 * cam.php nahm das Aktionstoken der Anlage an, und die Oberflaeche schrieb
 * deren Konfiguration (in WSL gemessen, Pruefung-ACTiKamera-1.9.22, Faelle
 * A1-A6). Ohne Wurzel lag der Zwischenspeicher in /tmp/actikamera - demselben
 * Ordner, aus dem die Anlage PTEST liest. Bauart bw_paths() aus
 * Beschattungswaechter 0.9.21, dort aus tb_paths() (Spotpreis-Tibber 0.9.19).
 *
 * 'ordner' ist der Ordnername auf der Anlage (fuer Adressen und Pfade),
 * 'fremd' im Archivmodus die gefundene Wurzel, in der diese Datei NICHT
 * installiert liegt - fuer die Meldung von cam_keine_wurzel_abbruch().
 */
function cam_paths()
{
    static $p = null;
    if ($p !== null) {
        return $p;
    }
    /* Von LBPPLUGINDIR zaehlt nur der letzte Pfadteil, und die Namen, die
       nachweislich kein Pluginordner sind, gelten auch dort nicht. */
    $lbp = basename(rtrim((string) getenv('LBPPLUGINDIR'), '/'));
    $lbp_gilt = ($lbp !== '' && !in_array($lbp,
        array('.', '/', 'html', 'htmlauth', 'plugins', 'bin', 'webfrontend'), true));
    $lb = cam_lbhome();
    $gefunden = $lb;
    $ordner = basename(__DIR__);
    if ($lb !== '') {
        $soll = @realpath($lb . '/webfrontend/html/plugins/' . basename(__DIR__));
        $ist = @realpath(__DIR__);
        $installiert = ($soll !== false && $ist !== false && $soll === $ist);
        $ausdruecklich = $lbp_gilt && $lb === rtrim((string) getenv('LBHOMEDIR'), '/');
        if ($installiert) {
            $ordner = basename(__DIR__);
        } elseif ($ausdruecklich) {
            $ordner = $lbp;
        } else {
            $lb = '';
        }
    }
    if ($lb === '') {
        /* Neben dem Plugin, nie an der Laufwerkswurzel und nie im
           Zwischenspeicher der Anlage. */
        $base = dirname(dirname(__DIR__));
        $p = array(
            'config' => $base . '/config/cam.json',
            'backup' => $base . '/config/cam.backup.json',
            'log' => $base . '/log/cam.log',
            'datadir' => $base . '/data',
            'archiv' => $base . '/data/archiv',
            'web' => __DIR__,
            'tmp' => $base . '/tmp',
            'lbhome' => '',
            'ordner' => $lbp_gilt ? $lbp : 'actikamera',
            'fremd' => $gefunden,
        );
        return $p;
    }
    $p = array(
        'config' => $lb . '/config/plugins/' . $ordner . '/cam.json',
        'backup' => $lb . '/config/plugins/' . $ordner . '.backup.json',
        'log' => $lb . '/log/plugins/' . $ordner . '/cam.log',
        /* 'datadir' ist das Verzeichnis, das der Installer bei jedem Update
           vollstaendig abraeumt - dort liegen nur fluechtige Sachen.
           'archiv' liegt DANEBEN und ueberlebt, wie die Zweitschrift der
           Konfiguration eine Ebene darueber. */
        'datadir' => $lb . '/data/plugins/' . $ordner,
        'archiv' => $lb . '/data/plugins/' . $ordner . '.archiv',
        'web' => $lb . '/webfrontend/html/plugins/' . $ordner,
        /* Seit 1.9.32 (A8) aus dem Ordnernamen statt fest "/tmp/actikamera" -
           bei FOLDER actikamera derselbe Pfad, die Merker ueberleben das
           Update. */
        'tmp' => '/tmp/' . $ordner,
        'lbhome' => $lb,
        'ordner' => $ordner,
        'fremd' => '',
    );
    return $p;
}

/**
 * Fuer bin/cam_cron.php: ohne Wurzel oder aus einem Archiv heraus nichts tun,
 * eine Meldung auf stderr, Rueckgabewert 1 - VOR allem, was sendet oder
 * schreibt. Bauart bw_keine_wurzel_abbruch() (Beschattungswaechter 0.9.21).
 */
function cam_keine_wurzel_abbruch($programm)
{
    $p = cam_paths();
    if ($p['lbhome'] !== '') {
        return;
    }
    if ($p['fremd'] !== '') {
        fwrite(STDERR, $programm . ': Diese Datei liegt nicht in der Installation unter '
            . $p['fremd'] . "\n"
            . '(ausgepacktes Archiv oder Pruefordner). Damit nichts in die Anlage kommt,' . "\n"
            . 'wurde nichts gesendet und nichts geschrieben.' . "\n"
            . 'Abhilfe: das Programm aus ' . $p['fremd'] . '/bin/plugins/<ordner> aufrufen' . "\n"
            . 'oder LBHOMEDIR und LBPPLUGINDIR ausdruecklich setzen.' . "\n");
        exit(1);
    }
    fwrite(STDERR, $programm . ': Es wurde kein LoxBerry-Wurzelverzeichnis gefunden.' . "\n"
        . '$LBHOMEDIR ist nicht gesetzt, und oberhalb von ' . __DIR__ . ' traegt kein' . "\n"
        . 'Verzeichnis config/plugins, data/plugins und config/system/general.json.' . "\n"
        . 'Es wurde nichts gesendet und nichts geschrieben.' . "\n");
    exit(1);
}

/* ==================================================================
 * Die Marke "Aktualisierung laeuft"
 * ==================================================================
 *
 * Zwischen dem Anlegen der neuen Cron-Datei und postinstall.sh liegt beim
 * Upgrade fast eine Minute (Regeln/06, am Installationsprotokoll des Geraets
 * vom 08.09.2026 gemessen: Cron-Datei 03:31:32, postinstall 03:32:24). In
 * dieser Luecke ist cam.json das "{}" aus dem Archiv, und die eingestellten
 * Werte liegen nur in der Zweitschrift.
 *
 * Gemessen in WSL (Pruefung-ACTiKamera-1.9.20/messe_oberflaeche.sh, Faelle
 * marke_frisch und marke_fehlt, 17.09.2026):
 *   - die Oberflaeche, in dieser Zeit geoeffnet, schrieb 87 Schluessel nach
 *     cam.json UND in die Zweitschrift; die Zweitschrift hatte danach
 *     dieselbe Pruefsumme wie die Vorgabenkonfiguration.
 *   - der Minutentakt schrieb betrieb.json im Archiv mit dem Ergebnis eines
 *     Abrufs ohne Adresse und setzte den Bereinigungsmerker des Tages.
 *
 * preupgrade.sh legt die Marke als Erstes an, postupgrade.sh entfernt sie als
 * Letztes, uninstall raeumt sie weg. Sie liegt NEBEN dem Datenordner, weil
 * purge_installation den Ordner selbst loescht. Aelter als eine Stunde oder
 * unlesbar gilt sie nicht: eine abgebrochene Installation darf die Seite
 * nicht fuer immer stilllegen.
 */
function cam_upgrade_marke()
{
    $p = cam_paths();
    return dirname($p['datadir']) . '/' . basename($p['datadir']) . '.upgrade_laeuft';
}

function cam_upgrade_laeuft()
{
    $f = cam_upgrade_marke();
    clearstatcache(true, $f);
    $roh = @is_file($f) ? @file_get_contents($f) : false;
    if ($roh === false) {
        return false;
    }
    $roh = trim((string) $roh);
    if (!preg_match('/^[0-9]{1,12}\z/', $roh)) {
        return false;
    }
    $alter = time() - (int) $roh;
    // Ein paar Minuten "Zukunft" sind eine nachgestellte Uhr, keine Luege.
    return $alter > -300 && $alter < 3600;
}

/**
 * Traegt eine Konfiguration das Merkwort, an dem die Selbstheilung "Inhalt"
 * erkennt? Fuer diese Linie ist das der Aktionstoken: ohne ihn ist jede
 * Loxone-Adresse ungueltig, und eine Sicherung ohne ihn ist wertlos
 * (Regeln/05, Abschnitt "Zweitschrift und Selbstheilung": nach INHALT
 * entscheiden, nicht nach Form).
 */
function cam_hat_token($cfg)
{
    return is_array($cfg) && isset($cfg['aktionstoken'])
        && is_string($cfg['aktionstoken']) && $cfg['aktionstoken'] !== '';
}

/**
 * Was WIRKLICH in cam.json steht - ohne die Vorgaben aus cam_vorgaben().
 *
 * Die Oberflaeche schreibt beim blossen Oeffnen nur noch auf dieser
 * Grundlage: wer die Seite nur ansieht, waehlt keine Aufbewahrungsgrenze
 * (Hausregeln 4, "ein stiller Vorgabewert ist eine Annahme").
 */
function cam_config_roh()
{
    $p = cam_paths();
    clearstatcache(true, $p['config']);
    if (!is_file($p['config'])) {
        return array();
    }
    $d = json_decode((string) @file_get_contents($p['config']), true);
    return is_array($d) ? $d : array();
}

/**
 * Die Schluessel, die das Plugin SELBST wuerfelt - ohne dass jemand etwas
 * gewaehlt hat. Sie entstehen beim ersten Oeffnen der Oberflaeche und zaehlen
 * deshalb nicht als "eingerichtet" (siehe cam_config_eingerichtet).
 */
function cam_selbsterzeugte_schluessel()
{
    $aus = array('aktionstoken');
    for ($i = 1; $i <= CAM_MAX; $i++) {
        $aus[] = 'ausloeser_token' . cam_sx($i);
    }
    return $aus;
}

function cam_vorgaben()
{
    /* Herausgezogen aus cam_config(): die Vorgaben stehen weiterhin an
     * EINER Stelle, jetzt aber an einer abrufbaren. Die Sicherung
     * braucht die Schluesselliste, um Fremdes zu erkennen - ohne sie
     * koennte sie nur alles durchwinken. */
    return cam_ansage_vorgaben() + array(
    'stream_fps' => 2,           // Bilder je Sekunde im MJPEG-Strom
    'stream_maxsec' => 900,      // Notbremse: laengster Strom in Sekunden (Obergrenze 900)
    'stream_token' => '',        // optionales Kennwort fuer den Stromabruf
    'stream_mode' => 'auto',     // auto | mjpeg | rtsp (ffmpeg) | jpeg (Schnappschussfolge)
    'keep_days' => 90,           // Aufbewahrung der Aufnahmen in Tagen
    'clip_seconds' => 10,        // Laenge eines Videoclips
    'clip_fps' => 2,             // Bilder je Sekunde im Clip
    'notify' => array(),
    /* Seit 1.9.32 ab Werk 1 (Entscheidung 2, E-E11): eine Neuinstallation
       sendet ueber das Gateway, ohne dass jemand die Oberflaeche oeffnet. Eine
       eingerichtete Bestandsdatei ohne den Schluessel bekommt ueber die
       Lese-Regel cam_uebergang() weiter 0. */
    'mqtt_enabled' => 1,
    'mqtt_topic' => 'acti',
    'keep_max' => 0,             // max. Dateien je Archiv (0 = unbegrenzt)
    'timelapse' => 0,            // Zeitraffer-Aufnahme aktiv
    'timelapse_time' => '12:00', // taeglich zu dieser Uhrzeit
    'ai_url' => '',              // z. B. http://192.0.2.10:32168/v1/vision/detection
    'ai_min' => 50,              // Mindest-Konfidenz in %
    'webhook1' => '',            // POST mit JSON
    'webhook2' => '',            // GET mit ?bild=<URL>
    'aktionstoken' => '',        // Kennwort fuer alles, was etwas ausloest
    'archiv_pfad' => '',         // leer = data/plugins/<ordner>.archiv
    'pruef_minuten' => 5,        // Takt der Erreichbarkeitspruefung (0 = aus)
    'mindestpause' => 0,         // Sekunden zwischen zwei Aufnahmen von aussen (0 = aus)
    'keep_mb' => 0,              // Hoechstgroesse des Archivs in MB (0 = unbegrenzt)
    /* 1 = das letzte Bild liegt zusaetzlich unter der festen Adresse
       /plugins/<ordner>/letztesbild.jpg im UNANGEMELDETEN Webordner. Das ist
       der Zustand seit jeher und bleibt die Vorgabe - eine Kamera-Kachel, ein
       Webseiten-Baustein oder ein Push-Anhang haengt daran. Wer 0 waehlt,
       bekommt das Bild nur noch ueber cam.php?letztes=1 (und damit, wenn ein
       Stromkennwort gesetzt ist, nur mit Token). Neue Funktion, ab Werk aus:
       0 aendert das Verhalten, 1 nicht. */
    'bild_fest' => 1,
    /* Seit 1.9.32 (Entscheidung 2, E-E12): der HTTP-Lesezweig fuer Loxone
       (Statuszeile und ?json von cam.php). Neuinstallation 0 - Werte kommen
       ueber MQTT; eine eingerichtete Bestandsdatei ohne den Schluessel liest
       ihn als 1 (cam_uebergang(), postupgrade.sh schreibt ihn fest). Bilder,
       Livebild, e.php und Aktionen mit Aktionstoken haengen nicht daran. */
    'endpunkt_ein' => 0,
    /* Seit 1.9.32 (E-E1 bis E-E5): Befehle aus Loxone ueber die
       Befehlsbruecke annehmen (foto, clip, testpush) - ab Werk aus, wirkt nur
       mit mqtt_enabled. */
    'befehle_mqtt_ein' => 0,
);
}

/**
 * Schalter fuer die Selbstheilung der Konfiguration.
 *
 * Ohne Argument fragt er nur ab. Die Endpunkte im unangemeldeten Baum setzen
 * ihn als erste Anweisung auf false; danach liest cam_config() nur noch und
 * legt unter keinen Umstaenden etwas an - auch nicht ueber die vielen
 * mittelbaren Aufrufe (cam_kcfg, cam_kameras, cam_token_pruefen ...).
 */
function cam_selbstheilung($setzen = null)
{
    static $an = true;
    if ($setzen !== null) {
        $an = (bool) $setzen;
    }
    return $an;
}

/**
 * ALLE Vorgabewerte in einer Abbildung - die pluginweiten aus cam_vorgaben()
 * und die je Kamera aus cam_kamerafelder(), Kennziffer fuer Kennziffer.
 *
 * WARUM ES DIESE FUNKTION GIBT (1.9.17)
 * Bis 1.9.16 kannte nur cam_config() die vollstaendige Menge; sie baute sie
 * in ihrem Rumpf zusammen. cam_sicherung_lesen() pruefte daneben gegen die
 * nackten cam_vorgaben() - also gegen 22 statt 86 Schluessel. Folge: die
 * selbst erzeugte Sicherungsdatei wurde mit 64 Beanstandungen abgelehnt, und
 * eine Teildatei, die durchkam, loeschte Aktionstoken und Zugangsdaten.
 * Wer eine zweite Stelle mit derselben Liste braucht, ruft ab jetzt hier ab.
 */
function cam_alle_vorgaben()
{
    static $gemerkt = null;
    if ($gemerkt !== null) {
        return $gemerkt;
    }
    $aus = array();
    /* Die Schluessel, die es JE KAMERA gibt, stehen in cam_kamerafelder() -
       an einer Stelle, aus der sich Vorgaben, Oberflaeche und cam_kcfg()
       gleichermassen bedienen. Kamera 1 traegt kein Suffix. */
    foreach (cam_kamerafelder() as $ac_k => $ac_v) {
        for ($ac_i = 1; $ac_i <= CAM_MAX; $ac_i++) {
            $aus[$ac_k . cam_sx($ac_i)] = $ac_v;
        }
    }
    $gemerkt = $aus + cam_vorgaben();
    return $gemerkt;
}

/**
 * Die zulaessige Gestalt jedes Einstellwerts - an EINER Stelle.
 *
 * Zwei Verbraucher: der Speicher-Handler der Oberflaeche klemmt Zahlen an
 * diese Grenzen (was sich zurechtruecken laesst, wird zurechtgerueckt), und
 * cam_sicherung_lesen() weist ab, was nicht hineinpasst (eine Sicherung wird
 * nicht zurechtgebogen - sie stimmt oder sie stimmt nicht). Bis 1.9.16
 * standen die Grenzen vierzehnmal als Zahlenpaar im Speicher-Handler und
 * nirgends sonst; die Sicherung pruefte deshalb ueberhaupt keinen Wert.
 *
 * Je Kamera notiert ohne Kennziffer - cam_regel() schneidet sie ab.
 */
function cam_wertregeln()
{
    return array(
        'name'            => array('art' => 'text', 'max' => 64),
        'ausloeser_token' => array('art' => 'marke', 'max' => 64),
        'host'            => array('art' => 'text', 'max' => 128),
        'user'            => array('art' => 'text', 'max' => 64),
        'pass'            => array('art' => 'text', 'max' => 128),
        'channel'         => array('art' => 'zahl', 'min' => 1, 'max' => 16),
        'resolution'      => array('art' => 'text', 'max' => 32),
        /* "streng": kein Leerraum, keine Anfuehrungszeichen, kein < > im Wert -
           dieselbe Grenze wie das Formular (B-Nachzug 01.10.2026, Nr. 19).
           "adresse": leer oder einer der genannten Anfaenge. Bis 1.9.26 waren
           die drei Adressen hier "text": das Zurueckspielen nahm
           "kamera/bild.jpg" an, das Formular wies es danach bei jedem
           Speichern ab (gemessen, vb_acti2_bau_skripte/proben, Fall R1). */
        'snapcmd'         => array('art' => 'text', 'max' => 512, 'streng' => true),
        'snapurl'         => array('art' => 'adresse', 'max' => 512, 'streng' => true,
                                   'anfang' => array('http://', 'https://')),
        'auth'            => array('art' => 'wahl', 'werte' => array('auto', 'url', 'basic', 'digest')),
        'timeout'         => array('art' => 'zahl', 'min' => 2, 'max' => 30),
        'mjpeg_url'       => array('art' => 'adresse', 'max' => 512, 'anfang' => array('http://', 'https://')),
        'rtsp_url'        => array('art' => 'adresse', 'max' => 512, 'anfang' => array('rtsp://')),
        'rtsp_port'       => array('art' => 'zahl', 'min' => 1, 'max' => 65535),
        'rtsp_stream'     => array('art' => 'zahl', 'min' => 1, 'max' => 2),
        'rtsp_quality'    => array('art' => 'zahl', 'min' => 2, 'max' => 15),

        'stream_fps'      => array('art' => 'komma', 'min' => 0.2, 'max' => 10),
        'stream_maxsec'   => array('art' => 'zahl', 'min' => 5, 'max' => 900),
        'stream_mode'     => array('art' => 'wahl', 'werte' => array('auto', 'mjpeg', 'jpeg', 'rtsp')),
        'stream_token'    => array('art' => 'marke', 'max' => 64),
        'keep_days'       => array('art' => 'zahl', 'min' => 0, 'max' => 3650),
        'clip_seconds'    => array('art' => 'zahl', 'min' => 2, 'max' => 60),
        'clip_fps'        => array('art' => 'zahl', 'min' => 1, 'max' => 5),
        'notify'          => array('art' => 'notify'),
        /* Steht in der Konfiguration unter notify.push_minutes, wird also von
           der notify-Regel mitgeprueft; die Grenzen holt sich der
           Speicher-Handler trotzdem von hier, damit es sie nur einmal gibt. */
        'push_minutes'    => array('art' => 'zahl', 'min' => 1, 'max' => 30),
        // notify.push, ebenso nur ueber die notify-Regel (C2).
        'push'            => array('art' => 'zahl', 'min' => 0, 'max' => 1),
        'mqtt_enabled'    => array('art' => 'zahl', 'min' => 0, 'max' => 1),
        /* Eigene Art seit 1.9.23 (M5): Teile aus A-Z a-z 0-9 _ -, getrennt
           durch EINEN Schraegstrich. Bis 1.9.22 nahm das Formular haus/acti an,
           die Regel "marke" kannte keinen Schraegstrich - die eigene
           Sicherung liess sich danach nicht mehr zurueckspielen. */
        'mqtt_topic'      => array('art' => 'thema', 'max' => 64),
        'keep_max'        => array('art' => 'zahl', 'min' => 0, 'max' => 100000),
        'keep_mb'         => array('art' => 'zahl', 'min' => 0, 'max' => 1000000),
        'timelapse'       => array('art' => 'zahl', 'min' => 0, 'max' => 1),
        'timelapse_time'  => array('art' => 'zeit'),
        'ai_url'          => array('art' => 'text', 'max' => 512),
        'ai_min'          => array('art' => 'zahl', 'min' => 1, 'max' => 99),
        'webhook1'        => array('art' => 'text', 'max' => 512),
        'webhook2'        => array('art' => 'text', 'max' => 512),
        'aktionstoken'    => array('art' => 'marke', 'max' => 64),
        'archiv_pfad'     => array('art' => 'text', 'max' => 512),
        'pruef_minuten'   => array('art' => 'zahl', 'min' => 0, 'max' => 1440),
        'mindestpause'    => array('art' => 'zahl', 'min' => 0, 'max' => 3600),
        'bild_fest'       => array('art' => 'zahl', 'min' => 0, 'max' => 1),
        // Seit 1.9.32 (Pflicht, Entwurf 2.10): sonst wiese die Sicherung beide als "unbekannt" ab.
        'endpunkt_ein'    => array('art' => 'zahl', 'min' => 0, 'max' => 1),
        'befehle_mqtt_ein' => array('art' => 'zahl', 'min' => 0, 'max' => 1),
    );
}

/**
 * Die Regel zu einem Schluessel.
 *
 * Zuerst der Schluessel selbst - sonst verloere "webhook2" seine Regel an
 * einen Stamm "webhook", den es gar nicht gibt. Erst danach, und nur wenn der
 * Stamm wirklich ein Kamerafeld ist, wird die Kennziffer abgeschnitten.
 */
function cam_regel($schluessel)
{
    $r = cam_wertregeln();
    $s = (string) $schluessel;
    if (isset($r[$s])) {
        return $r[$s];
    }
    if (preg_match('/^(.*?)([2-9][0-9]*)\z/', $s, $m)) {
        $kf = cam_kamerafelder();
        $nr = (int) $m[2];
        if (isset($kf[$m[1]]) && isset($r[$m[1]]) && $nr >= 2 && $nr <= CAM_MAX) {
            return $r[$m[1]];
        }
    }
    return null;
}

/** Untergrenze bzw. Obergrenze aus der Regeltabelle - fuer den Speicher-Handler. */
function cam_min($schluessel, $ersatz = 0)
{
    $r = cam_regel($schluessel);
    return ($r !== null && isset($r['min'])) ? $r['min'] : $ersatz;
}

function cam_max($schluessel, $ersatz = 0)
{
    $r = cam_regel($schluessel);
    return ($r !== null && isset($r['max'])) ? $r['max'] : $ersatz;
}

/**
 * Taugt dieser Wert ueberhaupt fuer eine Einstellung?
 *
 * Vor jeder schluesselgenauen Pruefung: kein Feld, kein Objekt, keine
 * Steuerzeichen, keine unbegrenzte Laenge. Ein Zeilenumbruch in einem Wert,
 * der spaeter in eine zeilenweise gelesene Datei geht, erzeugt dort eine
 * zweite Zeile - genau der Weg, ueber den sich beim Saugroboter eine
 * zusaetzliche publish-Zeile einschleusen liess.
 */
function cam_wert_taugt($v)
{
    if (is_array($v) || is_object($v) || is_bool($v) || is_null($v)) {
        return false;
    }
    $s = (string) $v;
    if (strlen($s) > 4096) {
        return false;
    }
    /* Der Tabulator zaehlt seit 1.9.23 mit (U9): "5\t" nahm die Sicherung
       unter PHP 8.4/8.5 als Zahl an, unter 7.4 nicht. */
    return preg_match('/[\x00-\x1F\x7F]/', $s) !== 1;
}

/**
 * Eine Uhrzeit hh:mm von 00:00 bis 23:59 - EINE Stelle fuer Formular und
 * Sicherung (U3, B6). Bis 1.9.22 nahm das Formular 25:77 an, die Sicherung
 * 99:99; der Zeitraffer lief danach nie.
 */
function cam_uhrzeit_gueltig($s)
{
    return is_string($s) && preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]\z/', $s) === 1;
}

/**
 * Das MQTT-Themenpraefix pruefen - EINE Regel fuer Formular und Sicherung
 * (M5). Rueckgabe '' = zulaessig, sonst der Grund.
 *
 * Gewaehlt ist: der Schraegstrich ist ueberall zulaessig, aber nur ZWISCHEN
 * zwei Teilen. haus/acti ist in der Themenwelt ueblich; bis 1.9.22 nahm das
 * Formular es an und die Sicherung wies es ab. Abgewiesen bleibt, was ein
 * leeres Teilthema erzeugt (hof/ ergab hof//OK), und jedes Zeichen, das in
 * MQTT etwas bedeutet (# +) oder das Gateway zerlegt (Leerraum).
 */
function cam_thema_pruefen($s)
{
    if (!is_string($s) || $s === '') {
        return 'leer';
    }
    if (strlen($s) > 64) {
        return 'zu lang (hoechstens 64 Zeichen)';
    }
    if (!preg_match('#^[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-]+)*\z#', $s)) {
        return 'unzulaessige Zeichen';
    }
    /* 1.9.48 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): kein Praefix
       auf einem gemeinsamen Bereich unter haus/ - fuer Formular und Zurueckspielen. Ein schon
       gespeichertes bleibt in Betrieb; der Reiter Test meldet es (cam_pruef_praefix_haus()). */
    if (hb_bereich($s) !== '') {
        return sprintf(cam_t('HAUSBEREICH.SICH_W'), hb_bereich($s));
    }
    return '';
}

/**
 * Ist dieser Wert fuer DIESE Einstellung zulaessig?
 *
 * Rueckgabe: '' = in Ordnung, sonst ein kurzer Grund fuer die Beanstandung.
 * Fail closed: ein Schluessel ohne Regel wird abgewiesen, nicht durchgelassen
 * - sonst waere jede neue Einstellung ungeprueft, bis jemand daran denkt.
 */
function cam_wert_pruefen($schluessel, $wert)
{
    if ($schluessel === 'schaubild') { return schaubild_block_ok($wert) ? '' : 'schaubild'; }
    $ac_aw = cam_ansage_wert($schluessel, $wert);     // 1.9.35
    if ($ac_aw !== null) { return $ac_aw ? '' : 'ansage'; }
    $r = cam_regel($schluessel);
    if ($r === null) {
        return 'unbekannt';
    }
    if ($r['art'] === 'notify') {
        if (!is_array($wert)) {
            return 'kein Feld';
        }
        /* Dieselben Grenzen wie im Formular (C2): bis 1.9.22 genuegte
           is_numeric, und push_minutes 99999 hielt PUSHAKTIV nach jeder
           Aufnahme rund 69 Tage lang auf 1. */
        foreach ($wert as $nk => $nv) {
            if ($nk !== 'push' && $nk !== 'push_minutes') {
                return 'unzulaessiger Eintrag';
            }
            $ng = cam_wert_pruefen($nk, $nv);
            if ($ng !== '') {
                return $nk . ': ' . $ng;
            }
        }
        return '';
    }
    if (!cam_wert_taugt($wert)) {
        return 'unzulaessige Form';
    }
    /* Zeichenketten bleiben Zeichenketten: ein Token oder eine Adresse als
       Zahl wird nicht still umgedeutet. */
    if (in_array($r['art'], array('text', 'adresse', 'marke', 'wahl', 'zeit', 'thema'), true) && !is_string($wert)) {
        return 'keine Zeichenkette';
    }
    $s = (string) $wert;
    /* Leerraum am Rand wird abgewiesen, nicht abgeschnitten (U9, Regel vom
       24.09.2026) - unter 7.4, 8.4 und 8.5 gleich. */
    if (trim($s) !== $s) {
        return 'Leerraum am Rand';
    }
    switch ($r['art']) {
        case 'zahl':
            if (!preg_match('/^-?[0-9]+\z/', $s)) { return 'keine ganze Zahl'; }
            $z = (int) $s;
            if ($z < $r['min'] || $z > $r['max']) { return 'ausserhalb ' . $r['min'] . '..' . $r['max']; }
            return '';
        case 'komma':
            // Ein Muster statt is_numeric: dessen Leerraumregel wechselt mit der PHP-Fassung.
            if (!preg_match('/^-?[0-9]+(\.[0-9]+)?\z/', $s)) { return 'keine Zahl'; }
            $f = (float) $s;
            if ($f < $r['min'] || $f > $r['max']) { return 'ausserhalb ' . $r['min'] . '..' . $r['max']; }
            return '';
        case 'wahl':
            return in_array($s, $r['werte'], true) ? '' : 'nicht in der Auswahl';
        case 'marke':
            /* Weit gefasst, wie Token wirklich aussehen - ein zu enges Muster
               verwirft ein von Hand gesetztes oder aus einer aelteren Fassung
               uebernommenes Token, und der Schaden ist derselbe wie bei einem
               verlorenen (VolkswagenID 0.9.11). Leer ist zulaessig: das heisst
               "kein Token gesichert", kein unzulaessiger Wert. */
            return preg_match('/^[A-Za-z0-9_.\-]{0,' . (int) $r['max'] . '}\z/', $s) === 1 ? '' : 'unzulaessige Zeichen';
        case 'zeit':
            return cam_uhrzeit_gueltig($s) ? '' : 'keine Uhrzeit 00:00 bis 23:59';
        case 'thema':
            return cam_thema_pruefen($s);
        case 'adresse':
            if (strlen($s) > (int) $r['max']) { return 'zu lang'; }
            if (!empty($r['streng']) && preg_match('/["\'<>\s]/', $s)) {
                return 'Leerraum, Anfuehrungszeichen oder < > im Wert';
            }
            if ($s === '') { return ''; }
            foreach ($r['anfang'] as $ac_anf) {
                if (stripos($s, $ac_anf) === 0) { return ''; }
            }
            return 'muss mit ' . implode(' oder ', $r['anfang']) . ' beginnen';
        default:
            if (!empty($r['streng']) && preg_match('/["\'<>\s]/', $s)) {
                return 'Leerraum, Anfuehrungszeichen oder < > im Wert';
            }
            return strlen($s) <= (int) $r['max'] ? '' : 'zu lang';
    }
}

/**
 * Die Konfiguration lesen und mit den Vorgaben vervollstaendigen.
 *
 * $erzeugen = false schaltet die Selbstheilung ab. Der unangemeldete Bereich
 * ruft ausschliesslich so auf (cam_selbstheilung(false) am Kopf der
 * Endpunkte): bis 1.9.16 legte ein Aufruf ohne Token - korrekt mit HTTP 403
 * beantwortet - die Konfiguration aus der Zweitschrift wieder an. Wer sie
 * bewusst geleert hatte, bekam sie beim naechsten Kameraaufruf zurueck, ohne
 * es zu merken. Was ein Endpunkt anlegt, legt er nach der Tokenpruefung an.
 */
function cam_config($erzeugen = true)
{
    $p = cam_paths();
    /* Waehrend einer Aktualisierung wird nichts geheilt und nichts angelegt:
       in der Luecke holt postupgrade.sh zurueck, und jede Schreibbewegung
       hier verdraengte den Stand, den es zurueckholen soll. */
    if ($erzeugen && cam_selbstheilung() && !cam_upgrade_laeuft() && is_file($p['backup'])) {
        /* Entschieden wird nach INHALT, nicht nach Form (Regeln/05,
           "Die Selbstheilung entscheidet nach Inhalt"): eine halb
           geschriebene oder von Hand gekuerzte cam.json ist weder leer noch
           "{}", traegt aber kein Aktionstoken - bis 1.9.19 wurde in diesem
           Fall NICHT geheilt, sondern in der Oberflaeche ein neues Token
           gewuerfelt und ueber die Zweitschrift kopiert. Damit war das alte
           Token weg und jede Loxone-Adresse ungueltig (gemessen in WSL,
           messe_oberflaeche.sh, Fall ohne_token). */
        $ac_roh = is_file($p['config']) ? @file_get_contents($p['config']) : false;
        $ac_ist = ($ac_roh === false) ? null : json_decode(trim((string) $ac_roh), true);
        if (!cam_hat_token($ac_ist)) {
            $ac_zweit = json_decode((string) @file_get_contents($p['backup']), true);
            if (cam_hat_token($ac_zweit)) {
                /* is_dir() davor: ohne die Wache meldet PHP 7.4 bei jedem Lauf
                   "mkdir(): File exists", und ein ueber set_error_handler()
                   eingehaengter Aufnehmer sieht das trotz @ (Pruefstand-Laerm). */
                if (!is_dir(dirname($p['config']))) {
                    @mkdir(dirname($p['config']), 0775, true);
                }
                /* Was verdraengt wird, geht nicht verloren: alles ausser
                   leer, "{}" und "[]" bleibt daneben liegen - mit 0600, es
                   kann Zugangsdaten tragen. */
                $ac_rest = ($ac_roh === false) ? '' : preg_replace('/\s+/', '', (string) $ac_roh);
                if ($ac_rest !== '' && $ac_rest !== '{}' && $ac_rest !== '[]') {
                    cam_kaputt_aufheben();
                }
                @copy($p['backup'], $p['config']);
                @chmod($p['config'], 0600);
                /* Den Zustand VOR der Heilung festhalten (U10, Regeln/05):
                   sonst saehe der Reiter Test nur die geheilte Datei, und die
                   Zeile "Konfiguration heil" stuende immer auf Haken. */
                if (!is_dir(dirname(cam_heil_merker()))) {
                    @mkdir(dirname(cam_heil_merker()), 0775, true);
                }
                @file_put_contents(cam_heil_merker(), date('c') . ' '
                    . (($ac_roh === false) ? 'fehlte' : (is_array($ac_ist) ? 'ohne Token' : 'unlesbar')) . "\n");
            }
        }
    }
    $cfg = is_file($p['config']) ? (json_decode((string) file_get_contents($p['config']), true) ?: array()) : array();
    if (!is_array($cfg)) {
        $cfg = array();
    }
    /* Die Lese-Regel fuer Bestandsdateien (seit 1.9.32, N1): eine
       eingerichtete Datei ohne endpunkt_ein liest 1, ohne mqtt_enabled 0 -
       VOR den Vorgaben, die sonst die neuen Werte 0 bzw. 1 setzten. */
    $cfg += cam_uebergang($cfg);
    $cfg += cam_alle_vorgaben();
    if (!is_array($cfg['notify'])) {
        $cfg['notify'] = array();
    }
    $cfg['notify'] += array('push' => 1, 'push_minutes' => 2);
    return cam_wirksam($cfg);
}

/**
 * Zahlen und Schalter, wie der Betrieb sie verwendet. Was in cam.json nicht passt, bleibt dort stehen und wird gemeldet
 * (cam_lade_beanstandungen()). Nach oben offen bleiben Aufbewahrung, Abstaende und Kanal: eine Grenze loeschte sonst Aufnahmen.
 */
function cam_wirksam(array $cfg)
{
    static $regeln = null;
    if ($regeln === null) {
        $regeln = array();
        foreach (cam_alle_vorgaben() as $k => $v) {
            $r = cam_regel($k);
            if ($r !== null && ($r['art'] === 'zahl' || $r['art'] === 'komma')) { $regeln[$k] = array(rtrim($k, '234'), $r['min'], $r['max'], $v); }
        }
    }
    foreach ($regeln as $k => $x) {
        list($feld, $min, $max, $vorgabe) = $x;
        $w = $cfg[$k];
        if ((is_int($w) && $w >= $min && $w <= $max) || cam_wert_pruefen($k, $w) === '') { continue; }
        if (is_array($w)) {
            $w = strpos($feld, 'keep_') === 0 ? 0 : $vorgabe;
        } elseif ($min === 0 && $max === 1) {
            $w = $feld === 'endpunkt_ein' ? ((int) $w === 1 ? 1 : 0) : (empty($w) ? 0 : 1);
        } elseif ($feld === 'rtsp_stream') {
            $w = (int) $w === 1 ? 1 : 2;
        } elseif ($feld === 'timeout') {
            $w = (int) $w > 0 ? max($min, min($max, (int) $w)) : 8;
        } elseif ($feld === 'stream_fps') {
            $w = (float) $w >= $min ? min((float) $max, (float) $w) : 2.0;
        } elseif (in_array($feld, array('channel', 'keep_days', 'keep_max', 'keep_mb', 'pruef_minuten', 'mindestpause'), true)) {
            $w = max($min, (int) $w);
        } else {
            $w = max($min, min($max, (int) $w));
        }
        $cfg[$k] = $w;
    }
    return $cfg;
}

/* ---------------- Lade-Beanstandungen (Regeln/05, Sicherungsmodul) ----------------
 * Was im Betrieb nicht so gilt, wie es in cam.json steht, wird gemeldet (Reiter Test, gelber Kasten, einmal im
 * Protokoll) und nie in die Datei zurueckgeschrieben. */

/** Die rohen Werte von cam.json, null = keine lesbare Datei. Schreibt nichts. */
function cam_lade_roh()
{
    $f = cam_paths()['config'];
    clearstatcache(true, $f);
    $d = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    return is_array($d) ? $d : null;
}

function cam_lade_b($maskiert = true)
{
    $b = cam_sicherung_beschreibung();
    $b['geheim'] = array_map(function ($n) { return 'tts.' . $n; }, ansage_geheim());
    foreach (array('stream_token', 'ai_url', 'webhook1', 'webhook2') as $f) { $b['geheim'][] = $f; }
    for ($i = 1; $i <= CAM_MAX; $i++) {     // in den Adressen der Kamera stehen Benutzer und Kennwort
        foreach (array('pass', 'ausloeser_token', 'host', 'snapurl', 'snapcmd', 'mjpeg_url', 'rtsp_url') as $f) { $b['geheim'][] = $f . cam_sx($i); }
    }
    $d = cam_lade_roh();
    if (isset($d['tts']) && !is_array($d['tts'])) { $b['geheim'][] = 'tts'; }
    if (!$maskiert) { $b['e'] = function ($s) { return (string) $s; }; }
    $pruefen = $b['pruefen'];
    $b['pruefen'] = function ($k, $w) use ($pruefen) {     // ein Praefix im gemeinsamen Bereich hat seine eigene Zeile im Reiter Test
        return $k === 'mqtt_topic' && is_string($w) && hb_bereich($w) !== '' ? '' : $pruefen($k, $w);
    };
    return $b;
}

/** Der Stand, wie er im Betrieb gilt. */
function cam_lade_verwendet()
{
    $c = cam_config(false);
    $c['tts'] = cam_tts($c);
    $c['ansage_regeln'] = cam_ansage_regeln($c);
    $c['meldung'] = cam_meld_block($c);
    list($c['schaubild']) = schaubild_block($c['schaubild']);
    return $c;
}

function cam_lade_beanstandungen($maskiert = true)
{
    $d = cam_lade_roh();
    return $d === null ? array() : sicherung_lade_beanstandungen(cam_lade_b($maskiert), $d, cam_lade_verwendet());
}

/** Vor dem Schreiben: jedes beanstandete Feld, das $cfg nicht geaendert hat, bekommt seinen Dateiwert zurueck. */
function cam_lade_behalten(array $cfg)
{
    $d = cam_lade_roh();
    if ($d === null) { return $cfg; }
    $v = cam_lade_verwendet();
    list($cfg) = sicherung_lade_behalten($cfg, $d, $v, sicherung_lade_beanstandungen(cam_lade_b(false), $d, $v));
    return $cfg;
}

/** Knopf "Angezeigte Werte uebernehmen": array(neuer Stand, uebernommene Felder, Felder, in denen der gespeicherte Wert schon gilt). */
function cam_lade_uebernehmen(array $d)
{
    $v = cam_lade_verwendet();
    $l = sicherung_lade_beanstandungen(cam_lade_b(false), $d, $v);
    $gleich = array_filter($l, function ($x) use ($d, $v) {
        return is_array($x['pfad']) && sicherung_lade_gleich_tief(sicherung_pfad_holen($d, $x['pfad'])[1], sicherung_pfad_holen($v, $x['pfad'])[1]);
    });
    list($neu, $namen) = sicherung_lade_uebernehmen_stand($d, $v, array_diff_key($l, $gleich));
    return array($neu, $namen, array_values(array_column($gleich, 'feld')));
}

/** Einmal je Aenderung ins Protokoll (nur Namen und Gruende, nie Werte). */
function cam_lade_melden(array $beanst)
{
    $p = cam_paths();
    $f = $p['datadir'] . '/lade_beanstandungen.merk';
    $t = $p['tmp'] . '/lade_beanstandungen.merk';
    if (is_dir($f) || !is_writable(is_file($f) ? $f : $p['datadir'])) { $f = $t; }
    $melden = sicherung_lade_melden_faellig($beanst, $f);
    clearstatcache(true, $f);
    if ($melden && $f !== $t && (!is_file($f) || (int) @filesize($f) === 0)) {     // Datentraeger voll
        if (!is_dir($p['tmp'])) { @mkdir($p['tmp'], 0775, true); }
        $melden = sicherung_lade_melden_faellig($beanst, $t);
    }
    if ($melden) { cam_log(sicherung_lade_protokollzeile($beanst)); }
}

/** Steht in cam.json etwas, das kein lesbares JSON-Objekt ist? */
function cam_config_kaputt()
{
    $f = cam_paths()['config'];
    clearstatcache(true, $f);
    $roh = is_file($f) ? trim((string) @file_get_contents($f)) : '';
    return $roh !== '' && !is_array(json_decode($roh, true));
}

/** Den verdraengten Stand daneben aufheben (0600, er kann Zugangsdaten tragen); eine fruehere Kopie bleibt. */
function cam_kaputt_aufheben()
{
    $f = cam_paths()['config'];
    $ziel = $f . '.kaputt';
    if (is_file($ziel)) { $ziel .= '.' . date('YmdHis'); }
    return cam_datei_schreiben($ziel, (string) @file_get_contents($f), 0600);
}

/** Wo die Selbstheilung festhaelt, dass sie geheilt hat (Datenordner). */
function cam_heil_merker()
{
    return cam_paths()['datadir'] . '/konfig_geheilt.txt';
}

/**
 * Hat jemand Einstellungen gespeichert - steht also in cam.json mindestens
 * ein Schluessel, den das Plugin nicht selbst wuerfelt -, oder ist alles nur
 * das, was cam_config() aus den Vorgaben ergaenzt?
 *
 * Fehlt cam.json, ist sie leer, unlesbar, "{}" (so legt postinstall.sh sie
 * an) oder traegt sie ausser den Token aus cam_selbsterzeugte_schluessel()
 * nichts, dann sind alle Werte aus cam_config() Vorgaben. Fuer Anzeige und
 * Abruf reicht das; fuer etwas, das LOESCHT, nicht: keep_days 90 ist eine
 * Annahme, keine Einstellung. Gemessen in WSL am Minutentakt in der
 * Upgrade-Luecke (Fall E, Pruefung-ACTiKamera-1.9.20/messe_upgradeluecke.sh)
 * und an der ersten Oeffnung nach einer Neuinstallation (messe_oberflaeche.sh,
 * Fall mit_altem_archiv).
 *
 * Rein lesend. Wer die Zweitschrift beruecksichtigen will, ruft vorher
 * cam_config() auf - das heilt, wo die Selbstheilung an ist.
 */
function cam_config_eingerichtet()
{
    $p = cam_paths();
    clearstatcache(true, $p['config']);
    if (!is_file($p['config'])) {
        return false;
    }
    $roh = json_decode((string) @file_get_contents($p['config']), true);
    if (!is_array($roh)) {
        return false;
    }
    /* Die selbst erzeugten Token zaehlen NICHT mit. Sie entstehen beim ersten
       Oeffnen der Oberflaeche, ohne dass jemand etwas gewaehlt hat; stuenden
       sie allein in cam.json, galte die Konfiguration als eingerichtet, und
       die Bereinigung liefe mit den 90 Vorgabetagen. Gemessen in WSL am
       17.09.2026 (messe_oberflaeche.sh, Fall mit_altem_archiv): nach dem
       blossen Oeffnen der Seite loeschte der naechste Takt zwei Aufnahmen aus
       dem Archiv einer frueheren Installation. */
    foreach (cam_selbsterzeugte_schluessel() as $ac_s) {
        unset($roh[$ac_s]);
    }
    return count($roh) > 0;
}

/**
 * Eine Datei vollstaendig schreiben - oder gar nicht (C8, Pruefung 29.09.2026).
 *
 * Nebendatei mit Prozessnummer und Zufallsanteil, die Rechte VOR dem Inhalt,
 * geschrieben ist erst, was GANZ geschrieben ist (fwrite === strlen, fflush,
 * fclose), dann die Nebendatei zuruecklesen und vergleichen, erst danach
 * umbenennen. Bis 1.9.22 schrieb cam_config_save() mit file_put_contents
 * unmittelbar in cam.json und setzte 0600 erst danach: bei voller Karte blieb
 * eine abgeschnittene cam.json liegen (in WSL gemessen, ulimit -f 1: 1024 Byte,
 * json_decode NULL), und bis zur naechsten Heilung wies der Endpunkt jeden
 * Loxone-Befehl ab. Bauform eb_json_schreiben() (Einspeisebremse 0.9.28).
 */
function cam_datei_schreiben($pfad, $inhalt, $rechte = null)
{
    $inhalt = (string) $inhalt;
    $ordner = dirname($pfad);
    if (!is_dir($ordner) && !@mkdir($ordner, 0775, true) && !is_dir($ordner)) {
        return false;
    }
    $tmp = $pfad . '.' . getmypid() . '.' . mt_rand(100000, 999999) . '.neu';
    $fh = @fopen($tmp, 'x');
    if ($fh === false) {
        return false;
    }
    if ($rechte !== null) {
        @chmod($tmp, $rechte);
    }
    $n = @fwrite($fh, $inhalt);
    $ok = ($n === strlen($inhalt)) && @fflush($fh);
    $ok = @fclose($fh) && $ok;
    clearstatcache(true, $tmp);
    if ($ok) {
        $ok = (@file_get_contents($tmp) === $inhalt);
    }
    if (!$ok || !@rename($tmp, $pfad)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/* $quittieren = false (seit 1.9.41) nur fuer cam_config_vervollstaendigen():
   das Nachtragen fehlender Vorgaben ist kein ausdrueckliches Speichern und
   darf den Merker der Selbstheilung nicht quittieren. */
function cam_config_save(array $cfg, $quittieren = true, $behalten = true)
{
    $p = cam_paths();
    if (cam_config_kaputt() && !cam_kaputt_aufheben()) { return false; }
    if ($behalten) { $cfg = cam_lade_behalten($cfg); }
    if (!is_dir(dirname($p['config']))) {
        @mkdir(dirname($p['config']), 0775, true);
    }
    $json = json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    // json_encode liefert bei ungueltigem UTF-8 false, und file_put_contents
    // schriebe dann eine Datei mit NULL Bytes - und meldete das als Erfolg.
    if ($json === false) {
        return false;
    }
    /* Ueber den Schreibhelfer, 0600 schon an der Nebendatei (C8). Die
       Zweitschrift entsteht erst, wenn cam.json zurueckgelesen denselben
       Inhalt traegt - eine halb geschriebene Konfiguration darf nie die
       Zweitschrift ersetzen. */
    $vorher = cam_adressen(cam_config(false));
    if (!cam_datei_schreiben($p['config'], $json, 0600)) {
        return false;
    }
    clearstatcache(true, $p['config']);
    if (@file_get_contents($p['config']) !== $json) {
        return false;
    }
    /* Ein ausdrueckliches Speichern quittiert den Merker der Selbstheilung
       (Reiter Test, Zeile "Konfiguration heil"). */
    if ($quittieren && is_file(cam_heil_merker())) {
        @unlink(cam_heil_merker());
    }
    /* Die Zweitschrift wird NIE durch einen Stand ersetzt, der weniger
       traegt. Gemessen in WSL am 17.09.2026 (messe_oberflaeche.sh, Fall
       Speichern/ohne_token): ein Speichervorgang ohne Aktionstoken machte aus
       einer Zweitschrift mit Token eine ohne - und damit aus dem einzigen
       Rueckweg eine wertlose Datei. Traegt die Zweitschrift selbst kein
       Token, wird sie fortgeschrieben wie bisher. */
    $ac_zweit = is_file($p['backup'])
        ? json_decode((string) @file_get_contents($p['backup']), true) : null;
    if (cam_hat_token($cfg) || !cam_hat_token($ac_zweit)) {
        /* Bis 1.9.22 copy() und chmod danach: die Zweitschrift entstand
           zuerst mit den Rechten der umask (0644) - mit Klartextkennwort. */
        cam_datei_schreiben($p['backup'], $json, 0600);
    } else {
        /* Die Selbstheilung waehrend dieser einen Zeile abschalten: cam_log()
           ruft cam_config(), und cam_config() wuerde genau jetzt aus der
           Zweitschrift heilen - also die eben geschriebene Datei wieder
           ueberschreiben, noch bevor cam_config_save() zurueckkehrt. Ein
           Speichern, das sich selbst zuruecknimmt, meldete trotzdem Erfolg. */
        $ac_alt = cam_selbstheilung();
        cam_selbstheilung(false);
        cam_log('Die Zweitschrift wurde nicht ueberschrieben: der gespeicherte Stand '
            . 'traegt kein Aktionstoken, die Zweitschrift schon.');
        cam_selbstheilung($ac_alt);
    }
    $nachher = cam_adressen($cfg);
    $stand = array();
    foreach ($vorher as $n => $a) { $stand[$a] = meld_merker_lesen(cam_zustandsdatei($n)); }
    foreach ($nachher as $n => $a) {     // was gemeldet ist, geht mit der Kamera an ihre neue Nummer
        if (isset($stand[$a]) && (!isset($vorher[$n]) || $vorher[$n] !== $a)) { meld_merker_schreiben(cam_zustandsdatei($n), $stand[$a]); }
    }
    meld_umziehen($vorher, $nachher, cam_ansage_k());
    return true;
}

/** Je eingerichteter Kamera ihre Adresse. */
function cam_adressen(array $cfg)
{
    $a = array();
    for ($i = 1; $i <= CAM_MAX; $i++) {
        $h = isset($cfg['host' . cam_sx($i)]) ? trim((string) $cfg['host' . cam_sx($i)]) : '';
        if ($h !== '') { $a[$i] = $h; }
    }
    return $a;
}

/** Leere Objekte des Rohtextes ($o, json_decode ohne true) im Feld $a wieder als Objekt fuehren (11.11.2026),
 *  damit json_encode() sie als {} und nicht als [] schreibt - oben wie verschachtelt, auch unter fremden
 *  Schluesseln. Nur fuer cam_config_vervollstaendigen(); das Speichern im Formular bleibt, wie es ist.
 *  Bauart Bewaesserung 0.9.56 (bw_json_leere_objekte()). */
function cam_json_leere_objekte($a, $o)
{
    if (!is_array($a)) { return $a; }
    if (is_object($o)) {
        if (!get_object_vars($o) && $a === array()) { return new stdClass(); }
        foreach ($a as $k => $v) {
            $ks = (string) $k;
            if (is_array($v) && property_exists($o, $ks)) { $a[$k] = cam_json_leere_objekte($v, $o->$ks); }
        }
    } elseif (is_array($o)) {
        foreach ($a as $k => $v) {
            if (is_array($v) && array_key_exists($k, $o)) { $a[$k] = cam_json_leere_objekte($v, $o[$k]); }
        }
    }
    return $a;
}

/**
 * Konfiguration vervollstaendigen (seit 1.9.41, Regeln/05 "Die Konfiguration
 * wird vervollstaendigt, nicht nur ergaenzt"; Bauform Docker NG 1.3.7).
 *
 * Bis 1.9.40 ergaenzte cam_config() fehlende Schluessel bei jedem Lesen nur
 * im Speicher; in cam.json kamen sie erst mit dem naechsten Speichern im
 * Formular. Aufgerufen vom Minutentakt (bin/cam_cron.php) vor dem ersten
 * Lesen der Konfiguration; weil nur bei FEHLENDEN Schluesseln geschrieben
 * wird, bleibt es bei einem Schreibvorgang.
 *
 * - Nur wenn cam.json ein Objekt ist, das Merkwort (Aktionstoken) traegt und
 *   eingerichtet ist (cam_config_eingerichtet()): eine fehlende, kaputte oder
 *   nur vom Oeffnen der Seite stammende Datei ist Sache der Selbstheilung
 *   bzw. des ersten Speicherns. Sonst galte eine Anlage, in der niemand etwas
 *   gewaehlt hat, als eingerichtet, und die Bereinigung liefe mit den
 *   Vorgabetagen (siehe cam_cron.php, Archiv-Bereinigung).
 * - Geschrieben werden die WERTE AUS DER DATEI, nicht die von cam_config()
 *   aufbereiteten; fremde Schluessel bleiben stehen. Fehlende Schluessel
 *   bekommen den Wert, den auch cam_config() liest: erst die Lese-Regel fuer
 *   Bestandsdateien (cam_uebergang()), dann die Vorgaben - sonst schaltete
 *   das Nachtragen von endpunkt_ein = 0 den Lesezweig einer Bestandsanlage
 *   still ab.
 * - Geschrieben wird ueber cam_config_save() (0600, Zweitschrift wie beim
 *   Speichern), ohne den Merker der Selbstheilung zu quittieren.
 * - Genau eine Protokollzeile mit den Namen, nie mit Werten.
 *
 * Rueckgabe: array('stand' => ruht|ohne_datei|ohne_merkwort|nicht_eingerichtet
 *                  |vollstaendig|ergaenzt|fehler, 'schluessel' => array(...))
 */
function cam_config_vervollstaendigen()
{
    if (!cam_selbstheilung() || cam_upgrade_laeuft()) {
        return array('stand' => 'ruht', 'schluessel' => array());
    }
    $p = cam_paths();
    clearstatcache(true, $p['config']);
    if (!is_file($p['config'])) {
        return array('stand' => 'ohne_datei', 'schluessel' => array());
    }
    $roh = @file_get_contents($p['config']);
    $datei = is_string($roh) ? json_decode($roh, true) : null;
    if (!is_array($datei) || !cam_hat_token($datei)) {
        return array('stand' => 'ohne_merkwort', 'schluessel' => array());
    }
    // Ein leeres Objekt der Datei ({}) bliebe nach json_decode(..., true) ein leeres Feld und kaeme beim
    // Schreiben als [] zurueck - der Rohwert wird erhalten, bevor ergaenzt wird (11.11.2026).
    $datei = cam_json_leere_objekte($datei, json_decode($roh));
    if (!cam_config_eingerichtet()) {
        return array('stand' => 'nicht_eingerichtet', 'schluessel' => array());
    }
    $soll = cam_uebergang($datei) + cam_alle_vorgaben();
    $fehlend = array();
    foreach ($soll as $k => $w) {
        if (!array_key_exists($k, $datei)) {
            if ($k === 'notify') {
                // dieselben Unterschluessel, die cam_config() beim Lesen ergaenzt
                $w = (is_array($w) ? $w : array()) + array('push' => 1, 'push_minutes' => 2);
            }
            $datei[$k] = $w;
            $fehlend[] = $k;
        }
    }
    if (!$fehlend) {
        return array('stand' => 'vollstaendig', 'schluessel' => array());
    }
    if (!cam_config_save($datei, false)) {
        cam_log('Konfiguration NICHT vervollstaendigt: cam.json liess sich nicht schreiben ('
            . count($fehlend) . ' fehlende Schluessel).');
        return array('stand' => 'fehler', 'schluessel' => $fehlend);
    }
    cam_log('Konfiguration vervollstaendigt - ' . count($fehlend)
        . ' fehlende Vorgaben in cam.json geschrieben: ' . implode(', ', $fehlend));
    return array('stand' => 'ergaenzt', 'schluessel' => $fehlend);
}

/**
 * Eine Datei unteilbar schreiben: erst daneben, dann umbenennen.
 *
 * WARUM: letztesbild.jpg und letztesbild.json werden von mehreren Ausloesern
 * beschrieben - Klingel, Bewegung, Handaufnahme, Cron. Loesen zwei davon
 * gleichzeitig aus, schreiben zwei Prozesse in dieselbe Datei, und wer sie in
 * diesem Augenblick liest, bekommt ein halbes Bild oder unvollstaendiges JSON.
 * rename() ist auf demselben Dateisystem unteilbar: der Leser sieht entweder
 * die alte oder die neue Fassung, nie eine halbe.
 */
/* ==================================================================
 * Aktionstoken
 *
 * cam.php liegt im unangemeldeten Bereich - dort kommt jedes Geraet im
 * Heimnetz hin. Bis 1.9.7 konnte damit jeder eine Aufnahme ausloesen, eine
 * Pushnachricht verschicken, das Archiv aufraeumen lassen und ueber ?diag=1
 * Benutzernamen, Passwortlaenge sowie erstes und letztes Zeichen des
 * Kamerapassworts abrufen.
 * ================================================================== */

/** Ein neues Aktionstoken wuerfeln. */
function cam_token_erzeugen()
{
    if (function_exists('random_bytes')) {
        return bin2hex(random_bytes(16));
    }
    // Rueckfall fuer Aufbauten ohne den Zufallsgenerator des Kerns.
    return md5(uniqid('', true) . microtime(true) . getmypid());
}

/**
 * Traegt die Anfrage das richtige Token?
 *
 * Fail closed: ohne eingerichtetes Token wird abgewiesen. Ein leeres Soll
 * darf nicht auf ein leeres Ist passen - sonst schuetzt die Pruefung genau
 * die Anlage nicht, bei der nie jemand ein Token gesetzt hat, und
 * hash_equals('', '') ist true.
 *
 * Rueckgabe: '' = in Ordnung, sonst der Fehlercode fuer die Antwort.
 */
function cam_token_pruefen($mitgegeben)
{
    $cfg = cam_config();
    $soll = (string) $cfg['aktionstoken'];
    if ($soll === '') {
        return 'KEIN_TOKEN_EINGERICHTET';
    }
    if (!is_string($mitgegeben) || $mitgegeben === '') {
        return 'TOKEN';
    }
    return hash_equals($soll, $mitgegeben) ? '' : 'TOKEN';
}

/**
 * Traegt die Anfrage das richtige Stromkennwort? (seit 1.9.43)
 *
 * Zwei Wege fuer dasselbe Kennwort: die Adresse (t=...) fuer Loxone - die
 * App und der Intercom-Baustein koennen keine Kopfzeilen setzen - und die
 * Kopfzeile X-Token fuer alle, die es koennen (Skripte, andere Plugins).
 * In der Kopfzeile steht das Kennwort in keinem Protokoll, das Adressen
 * aufzeichnet. Entscheidung des Hausherrn vom 17.11.2026. Der Name X-Token
 * ist derselbe, den das Sprachsteuerung-Plugin fuer sein Aktionstoken
 * annimmt; die Kopfzeile Authorization reicht Apache je nach Einbindung von
 * PHP nicht an das Skript weiter.
 *
 * Ohne hinterlegtes Stromkennwort bleibt alles frei abrufbar wie bisher
 * (Rueckgabe ''), gleich was die Anfrage mitbringt.
 *
 * Abgewiesen wird:
 *   - t als Liste (t[]=...) oder eine Kopfzeile, die kein Text ist;
 *   - Adresse UND Kopfzeile mit verschiedenen Werten, auch wenn einer davon
 *     stimmt: zwei Angaben, die sich widersprechen, sind eine Frage, keine
 *     Erlaubnis (WIDERSPRUCH);
 *   - kein Kennwort oder ein falsches (TOKEN).
 * Eine leere Kopfzeile oder ein leeres t= zaehlt als Angabe, nicht als
 * fehlend - fail closed.
 *
 * Rueckgabe: '' = in Ordnung, sonst der Grund fuer Protokoll und Antwort.
 */
function cam_stromtoken_pruefen($soll)
{
    $soll = (string) $soll;
    if ($soll === '') {
        return '';
    }
    $adresse = null;
    if (isset($_GET['t'])) {
        if (!is_string($_GET['t'])) {
            return 'TOKEN';
        }
        $adresse = $_GET['t'];
    }
    $kopf = null;
    if (isset($_SERVER['HTTP_X_TOKEN'])) {
        if (!is_string($_SERVER['HTTP_X_TOKEN'])) {
            return 'TOKEN';
        }
        $kopf = $_SERVER['HTTP_X_TOKEN'];
    }
    if ($adresse !== null && $kopf !== null && !hash_equals($adresse, $kopf)) {
        return 'WIDERSPRUCH';
    }
    $ist = $kopf !== null ? $kopf : (string) $adresse;
    return hash_equals($soll, $ist) ? '' : 'TOKEN';
}

/**
 * Ein kurzes Token wuerfeln - zum Abtippen gedacht.
 *
 * Ohne die Zeichen, die man beim Abschreiben verwechselt: kein l gegen 1,
 * kein O gegen 0. Zwoelf Stellen aus 31 Zeichen sind rund 0,8 Trillionen
 * Moeglichkeiten; im Heimnetz ist das reichlich fuer einen Aufruf, der ein
 * Bild aufnimmt.
 */
function cam_kurztoken()
{
    $zeichen = 'abcdefghjkmnpqrstuvwxyz23456789';
    $n = strlen($zeichen);
    $aus = '';
    for ($i = 0; $i < 12; $i++) {
        if (function_exists('random_int')) {
            $aus .= $zeichen[random_int(0, $n - 1)];
        } else {
            $aus .= $zeichen[mt_rand(0, $n - 1)];
        }
    }
    return $aus;
}

/**
 * Zu welcher Kamera gehoert dieses Ausloese-Token?
 *
 * Rueckgabe: die Kennziffer, oder 0 wenn keine passt. Fail closed - eine
 * Kamera ohne eingerichtetes Token passt auf gar nichts, auch nicht auf einen
 * leeren Aufruf.
 */
function cam_ausloeser_kamera($mitgegeben)
{
    if (!is_string($mitgegeben) || $mitgegeben === '') {
        return 0;
    }
    foreach (cam_kameras() as $id) {
        $k = cam_kcfg($id);
        $soll = (string) $k['ausloeser_token'];
        if ($soll !== '' && hash_equals($soll, $mitgegeben)) {
            return $id;
        }
    }
    return 0;
}

/**
 * Die vollstaendige Adresse, die in ein Geraet eingetragen wird.
 * Sie entsteht an EINER Stelle - die Oberflaeche zeigt genau das, was auch
 * wirklich gilt, samt Zeichenzahl.
 */
function cam_ausloeser_adresse($id, $host = '')
{
    if ($host === '') {
        $host = cam_host();
    }
    // Seit 1.9.32 (A8): der Ordnername aus cam_paths() - eine Stelle fuer Pfade und Adressen.
    $ordner = cam_paths()['ordner'];
    $k = cam_kcfg($id);
    $t = (string) $k['ausloeser_token'];
    return 'http://' . $host . '/plugins/' . $ordner . '/e.php?t=' . $t;
}

/**
 * Darf jetzt aufgenommen werden, oder ist die Mindestpause noch nicht um?
 *
 * Eine Kamera, die selbst ausloest, kann das im Sekundentakt tun - die
 * Vorgabe im ACTi-Web-Konfigurator ist ein Ausloesungsintervall von EINER
 * Sekunde. Ohne Bremse schreibt das Plugin dann 3600 Bilder je Stunde auf die
 * Karte.
 *
 * Ab Werk aus (0): eine Bremse, die niemand bestellt hat, verschluckt sonst
 * beim naechsten Update eine Klingelaufnahme, und das faellt erst auf, wenn
 * jemand vor der Tuer stand.
 *
 * Rueckgabe: 0 = darf, sonst die Zahl der noch verbleibenden Sekunden.
 */
/**
 * Die Zeitgrenze eines Netzabrufs fuer diese Kamera, in Sekunden.
 *
 * Sie steht als Einstellung je Kamera (2 bis 30 s) - und galt bis 1.9.16 nur
 * fuer den Bildabruf. Die Erreichbarkeitspruefung des Minutentakts nahm fest
 * 8 s, die Diagnose deckelte auf 6: wer eine langsame Kamera auf 30 s stellte,
 * bekam trotzdem "antwortet nicht", waehrend ?foto=1 tadellos lief. Die
 * Grenzen kommen aus derselben Tabelle wie die des Formulars.
 */
function cam_zeitgrenze($id = 1)
{
    $k = cam_kcfg($id);
    $t = (int) $k['timeout'];
    return max(cam_min('timeout'), min(cam_max('timeout'), $t > 0 ? $t : 8));
}

function cam_pause_rest($id)
{
    $cfg = cam_config();
    $sek = max(0, (int) $cfg['mindestpause']);
    if ($sek === 0) {
        return 0;
    }
    $f = cam_paths()['tmp'] . '/letzte' . cam_sx($id) . '.txt';
    if (!is_file($f)) {
        return 0;
    }
    $letzte = (int) @file_get_contents($f);
    if ($letzte > time() + 5) {     // Uhr zurueckgestellt: verwerfen, sonst sperrte er, sobald die alte Uhrzeit wieder erreicht ist
        @unlink($f);
        return 0;
    }
    $rest = $sek - abs(time() - $letzte);
    return $rest > 0 ? $rest : 0;
}

/* cam_pause_setzen() gibt es seit 1.9.17 nicht mehr: Merken und Pruefen sind
   zu cam_pause_nehmen() zusammengezogen, weil zwischen zwei getrennten
   Aufrufen ein Fenster lag. Eine Schreibfunktion, die niemand mehr ruft,
   bleibt nicht auskommentiert stehen. */

/**
 * Die Mindestpause in EINEM unteilbaren Griff pruefen und belegen.
 *
 * Rueckgabe: 0 = frei, der Merker ist gesetzt, der Aufrufer darf aufnehmen.
 * Sonst die verbleibenden Sekunden; dann wurde nichts gesetzt.
 *
 * WARUM ZUSAMMEN
 * Bis 1.9.16 standen Lesen (cam_pause_rest) und Schreiben (cam_pause_setzen)
 * als zwei Aufrufe nebeneinander. Zwischen ihnen liegt ein Fenster: eine
 * Kamera, die im Sekundentakt ausloest, und ein gleichzeitiger Aufruf aus
 * Loxone lesen beide denselben Stand und laufen beide durch - die Bremse
 * greift genau dann nicht, wenn sie gebraucht wird. flock() ueber Lesen UND
 * Schreiben schliesst das Fenster. Faellt die Sperre aus (kein Schreibrecht),
 * wird durchgelassen und nicht blockiert: eine Bremse ist kein Schutz,
 * und eine verpasste Klingelaufnahme waere der groessere Schaden.
 */
function cam_pause_nehmen($id)
{
    $cfg = cam_config();
    $sek = max(0, (int) $cfg['mindestpause']);
    if ($sek === 0) {
        return 0;
    }
    $p = cam_paths();
    if (!is_dir($p['tmp'])) {
        @mkdir($p['tmp'], 0775, true);
    }
    $f = $p['tmp'] . '/letzte' . cam_sx($id) . '.txt';
    $fh = @fopen($f, 'c+');
    if ($fh === false) {
        return cam_pause_rest($id);
    }
    if (!@flock($fh, LOCK_EX)) {
        fclose($fh);
        return cam_pause_rest($id);
    }
    $letzte = (int) trim((string) fread($fh, 32));
    $rest = $letzte > time() + 5 ? 0 : $sek - abs(time() - $letzte);
    if ($rest > 0) {
        @flock($fh, LOCK_UN);
        fclose($fh);
        return $rest;
    }
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, (string) time());
    fflush($fh);
    @flock($fh, LOCK_UN);
    fclose($fh);
    return 0;
}

/**
 * Merkmal gegen fremde Absender in den Formularen der Oberflaeche.
 *
 * Die Anmeldung des LoxBerry schuetzt nicht davor, dass eine fremde Seite
 * ein Formular unterschiebt - der Browser schickt die hinterlegten
 * Zugangsdaten mit. Ohne eingerichtetes Aktionstoken gibt es nichts zu
 * vergleichen; dann liefert die Funktion einen Leerstring, und die Pruefung
 * in der Oberflaeche weist ab, statt durchzulassen.
 */
function cam_formtoken()
{
    $cfg = cam_config();
    $t = (string) $cfg['aktionstoken'];
    return $t === '' ? '' : hash_hmac('sha256', 'formular-v1', $t);
}

function cam_schreibe_unteilbar($pfad, $inhalt)
{
    if ($inhalt === false || $inhalt === null) { return false; }
    $neben = $pfad . '.' . getmypid() . '.neu';
    if (@file_put_contents($neben, $inhalt) !== strlen($inhalt)) {
        @unlink($neben);
        return false;
    }
    if (!@rename($neben, $pfad)) {
        @unlink($neben);
        return false;
    }
    return true;
}

/* ---------------- Protokoll ---------------- */

function cam_log($msg)
{
    $p = cam_paths();
    $f = $p['log'];
    if (!is_dir(dirname($f))) {
        @mkdir(dirname($f), 0775, true);
    }
    /* Passwoerter niemals ins Protokoll - und zwar die aller Kameras.
       Bis 1.9.16 wurde nur $cfg['pass'] ersetzt, also Kamera 1; pass2 bis
       pass4 standen ungeschuetzt da. Aktionstoken und Stromkennwort
       gehoeren aus demselben Grund dazu. */
    foreach (cam_geheimnisse() as $ac_w) {
        if ($ac_w !== '') {
            $msg = str_replace($ac_w, '********', $msg);
        }
    }
    $msg = (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $msg);
    /* Kuerzen und Anhaengen unteilbar (E5, seit 1.9.32; Bauform Docker D14):
       bis 1.9.31 las ein Schreiber die Datei, schnitt sie auf 200 Zeilen und
       schrieb sie mit file_put_contents zurueck - schrieb ein zweiter (Takt,
       Endpunkt, Bruecke, abgekoppelte Aufnahme) dazwischen, war seine Zeile
       weg oder die Datei halb. Jetzt unter einer Sperre <log>.lock,
       geoeffnet mit fopen 'ce' - ein Kindprozess erbt sie nicht:  gekuerzt wird ueber eine
       Nebendatei mit rename, angehaengt mit FILE_APPEND | LOCK_EX. Geht die
       Sperre nicht, wird trotzdem angehaengt - eine verlorene Zeile waere
       schlimmer als eine ungekuerzte Datei. */
    $sp = @fopen($f . '.lock', 'ce');
    $gesperrt = ($sp !== false) && @flock($sp, LOCK_EX);
    clearstatcache(true, $f);
    if ($gesperrt && is_file($f) && filesize($f) > 512000) {
        $tail = array_slice(file($f, FILE_IGNORE_NEW_LINES) ?: array(), -200);
        $neben = $f . '.' . getmypid() . '.neu';
        if (@file_put_contents($neben, implode("\n", $tail) . "\n") !== false) {
            if (!@rename($neben, $f)) {
                @unlink($neben);
            }
        }
    }
    @file_put_contents($f, '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND | LOCK_EX);
    if ($gesperrt) {
        @flock($sp, LOCK_UN);
    }
    if ($sp !== false) {
        @fclose($sp);
    }
}

/** Die Geheimnisse der Konfiguration - EINE Liste fuer Protokoll und Einmalmeldung. */
function cam_geheimnisse()
{
    $cfg = cam_config();
    $ac_geheim = array();
    for ($ac_i = 1; $ac_i <= CAM_MAX; $ac_i++) {
        $ac_geheim[] = isset($cfg['pass' . cam_sx($ac_i)]) ? (string) $cfg['pass' . cam_sx($ac_i)] : '';
        $ac_geheim[] = isset($cfg['ausloeser_token' . cam_sx($ac_i)]) ? (string) $cfg['ausloeser_token' . cam_sx($ac_i)] : '';
    }
    $ac_geheim[] = (string) $cfg['aktionstoken'];
    $ac_geheim[] = (string) $cfg['stream_token'];
    /* Kennwoerter, die nur in einer vollstaendigen Adresse stehen */
    for ($ac_i = 1; $ac_i <= CAM_MAX; $ac_i++) {
        foreach (array('snapurl', 'snapcmd', 'mjpeg_url', 'rtsp_url') as $ac_f) {
            $ac_u = isset($cfg[$ac_f . cam_sx($ac_i)]) ? (string) $cfg[$ac_f . cam_sx($ac_i)] : '';
            if (preg_match('#//[^/@:\s]*:([^/@\s]+)@#', $ac_u, $ac_m) === 1) { $ac_geheim[] = $ac_m[1]; $ac_geheim[] = rawurldecode($ac_m[1]); }
            preg_match_all('/(?:^|[?&])(?:PWD|PASS|PASSWD|PASSWORD)=([^&\s]+)/i', $ac_u, $ac_m);
            foreach ($ac_m[1] as $ac_w) { $ac_geheim[] = $ac_w; $ac_geheim[] = rawurldecode($ac_w); }
        }
    }
    return array_values(array_unique($ac_geheim));
}

/* ==================================================================
 * Einmalmeldung nach dem POST (U1, Regeln/04 "Jeder POST-Handler endet mit
 * einer Umleitung"; Bauform eb_einmal_schreiben/eb_einmal_lesen,
 * Einspeisebremse 0.9.28)
 *
 * Eine Datei im Datenordner, 0600, beim folgenden GET gelesen UND geloescht;
 * aelter als 120 s wird verworfen. Sie traegt nur Meldungstexte; jedes
 * Geheimnis der Konfiguration (ab vier Zeichen, roh und maskiert) wird vorher
 * durch Sterne ersetzt (Regeln/04, Nachtrag Raumklima 17.09.2026).
 * ================================================================== */
function cam_einmal_datei()
{
    return cam_paths()['datadir'] . '/einmalmeldung.json';
}

function cam_geheim_tilgen($text)
{
    $text = (string) $text;
    foreach (cam_geheimnisse() as $ac_w) {
        if (strlen($ac_w) >= 4) {
            $text = str_replace(array($ac_w, htmlspecialchars($ac_w, ENT_QUOTES, 'UTF-8'), rawurlencode($ac_w)), '********', $text);
        }
    }
    return $text;
}

function cam_einmal_schreiben(array $m)
{
    $d = array(
        'zeit' => time(),
        'saved' => empty($m['saved']) ? 0 : 1,
        'note' => cam_geheim_tilgen(isset($m['note']) ? $m['note'] : ''),
        'note_rot' => empty($m['note_rot']) ? 0 : 1,
        'err' => cam_geheim_tilgen(isset($m['err']) ? $m['err'] : ''),
    );
    /* X-2: die abgewiesenen Eingaben EINES Formulars (cam_eingaben_sammeln()
       laesst Kennwoerter und Token nie hinein). */
    if (isset($m['eingaben']) && is_array($m['eingaben'])) {
        $d['eingaben'] = $m['eingaben'];
    }
    $js = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $js !== false && cam_datei_schreiben(cam_einmal_datei(), $js, 0600);
}

function cam_einmal_lesen()
{
    $f = cam_einmal_datei();
    clearstatcache(true, $f);
    if (!is_file($f)) {
        return null;
    }
    $d = json_decode((string) @file_get_contents($f), true);
    @unlink($f);
    if (!is_array($d) || !isset($d['zeit']) || abs(time() - (int) $d['zeit']) > 120) {
        return null;
    }
    return $d + array('saved' => 0, 'note' => '', 'note_rot' => 0, 'err' => '', 'eingaben' => null);
}

/* ==================================================================
 * Nach einer Beanstandung stehen die eingetippten Werte wieder im Formular
 * (X-2, Regeln/04, Hausregel seit 30.09.2026). Bis 1.9.25 zeigte der GET
 * nach der Umleitung die gespeicherten Werte; wer drei Felder richtig und
 * eines falsch eingab, tippte alle neu.
 * ================================================================== */

/** Die Felder je Formular, deren Eingabe zurueckreisen darf - nie Kennwort, nie Token. */
function cam_eingabe_felder($formular)
{
    if ($formular === 'mqtt') {
        return array('mqtt_enabled', 'mqtt_topic', 'befehle_mqtt_ein');
    }
    if ($formular !== 'settings') {
        return array();
    }
    $aus = array();
    for ($i = 1; $i <= CAM_MAX; $i++) {
        foreach (array('name', 'host', 'user', 'zugang_loeschen', 'auth', 'snapurl', 'snapcmd',
                       'resolution', 'timeout', 'channel', 'mjpeg_url', 'rtsp_url', 'rtsp_port',
                       'rtsp_stream', 'rtsp_quality') as $f) {
            $aus[] = $f . cam_sx($i);
        }
    }
    foreach (array('pruef_minuten', 'mindestpause', 'keep_days', 'clip_seconds', 'clip_fps',
                   'keep_max', 'keep_mb', 'timelapse', 'timelapse_time', 'ai_url', 'ai_min',
                   'webhook1', 'webhook2', 'notify_push', 'push_minutes', 'stream_fps',
                   'stream_maxsec', 'stream_mode', 'bild_fest') as $f) {
        $aus[] = $f;
    }
    return $aus;
}

/** Die geheimen Felder eines Formulars: sie werden markiert, ihr Wert reist nie. */
function cam_eingabe_geheimfelder($formular)
{
    if ($formular !== 'settings') {
        return array();
    }
    $aus = array('stream_token');
    for ($i = 1; $i <= CAM_MAX; $i++) {
        $aus[] = 'pass' . cam_sx($i);
    }
    return $aus;
}

/** Ein Haken: fehlt er im POST, war er abgewaehlt. */
function cam_eingabe_haken($feld)
{
    return in_array(preg_replace('/[2-9]\z/', '', (string) $feld),
                    array('mqtt_enabled', 'befehle_mqtt_ein', 'zugang_loeschen', 'timelapse', 'notify_push', 'bild_fest'), true);
}

/** Ein Adressfeld, in dem ein Kennwort stehen kann (im Formular maskiert, U6). */
function cam_eingabe_zugangsfeld($feld)
{
    return in_array(preg_replace('/[2-9]\z/', '', (string) $feld),
                    array('snapurl', 'snapcmd', 'mjpeg_url', 'rtsp_url'), true);
}

/**
 * Die abgewiesenen Eingaben EINES Formulars aus $_POST einsammeln.
 * $falsch: die beanstandeten Felder, $alt: die gespeicherte Konfiguration
 * (fuer die Masken der Adressfelder). Rueckgabe array(formular, werte,
 * falsch, neu_eintragen).
 */
function cam_eingaben_sammeln($formular, array $falsch, array $alt)
{
    $werte = array();
    $neu = array();
    foreach (cam_eingabe_felder($formular) as $f) {
        if (cam_eingabe_haken($f)) {
            $werte[$f] = isset($_POST[$f]) ? '1' : '0';
            continue;
        }
        if (!isset($_POST[$f]) || !is_string($_POST[$f])) {
            continue;
        }
        $v = $_POST[$f];
        if (strlen($v) > 1024 || !preg_match('//u', $v)) {
            continue;   // zu lang oder kein UTF-8: das Feld zeigt den gespeicherten Wert
        }
        if (cam_eingabe_zugangsfeld($f)) {
            /* Die Maske muss beim naechsten Absenden wieder DENSELBEN Wert
               ergeben. Traegt die Eingabe ein neues Kennwort, setzte die
               Maske das alte ein, und das neue ginge still verloren - dann
               reist das Feld nicht, und die Meldung nennt es. */
            $a = isset($alt[$f]) ? (string) $alt[$f] : '';
            $e = cam_zugang_entmaske($v, $a);
            $m = cam_zugang_maske($e);
            if (cam_zugang_entmaske($m, $a) !== $e) {
                $neu[] = $f;
                continue;
            }
            $v = $m;
        }
        // Ein Wert, der ein gespeichertes Geheimnis enthaelt, reist nicht.
        if (cam_geheim_tilgen($v) !== $v) {
            $neu[] = $f;
            continue;
        }
        $werte[$f] = $v;
    }
    $markierbar = array_merge(cam_eingabe_felder($formular), cam_eingabe_geheimfelder($formular));
    $falsch_ok = array();
    foreach (array_merge($falsch, $neu) as $f) {
        if (in_array($f, $markierbar, true) && !in_array($f, $falsch_ok, true)) {
            $falsch_ok[] = $f;
        }
    }
    return array('formular' => (string) $formular, 'werte' => $werte, 'falsch' => $falsch_ok,
                 'neu_eintragen' => $neu);
}

/**
 * Die zurueckgereisten Eingaben fuer DIESEN Seitenaufbau setzen (Feld) bzw.
 * lesen (ohne Argument). Beim Setzen wird nachgeprueft: nur bekannte Felder
 * des genannten Formulars, nur Zeichenketten, nie ein geheimes Feld als Wert.
 */
function cam_eingaben_aktiv($setzen = null)
{
    static $e = array('formular' => '', 'werte' => array(), 'falsch' => array());
    if (is_array($setzen)) {
        $f = (isset($setzen['formular']) && is_string($setzen['formular'])) ? $setzen['formular'] : '';
        $erlaubt = cam_eingabe_felder($f);
        $markierbar = array_merge($erlaubt, cam_eingabe_geheimfelder($f));
        $w = array();
        $fa = array();
        $roh_w = (isset($setzen['werte']) && is_array($setzen['werte'])) ? $setzen['werte'] : array();
        $roh_f = (isset($setzen['falsch']) && is_array($setzen['falsch'])) ? $setzen['falsch'] : array();
        foreach ($roh_w as $k => $v) {
            if (is_string($k) && in_array($k, $erlaubt, true) && is_string($v)) {
                $w[$k] = $v;
            }
        }
        foreach ($roh_f as $k) {
            if (is_string($k) && in_array($k, $markierbar, true)) {
                $fa[] = $k;
            }
        }
        $e = array('formular' => $erlaubt ? $f : '', 'werte' => $w, 'falsch' => $fa);
    }
    return $e;
}

/** Der Wert fuer ein Formularfeld: die zurueckgereiste Eingabe oder der gespeicherte. */
function cam_eingabe($feld, $gespeichert)
{
    $e = cam_eingaben_aktiv();
    return array_key_exists((string) $feld, $e['werte']) ? $e['werte'][(string) $feld] : $gespeichert;
}

/**
 * Eine Konfigurationssicht mit den Eingaben ueberlagern - fuer die Felder
 * $felder (ohne Kennziffer) der Kamera mit dem Suffix $sx. Gilt nur fuer das
 * Formular; Anzeigen ausserhalb lesen weiter die gespeicherten Werte.
 */
function cam_eingaben_ueberlagern(array $sicht, $sx, array $felder)
{
    foreach ($felder as $f) {
        $sicht[$f] = cam_eingabe($f . $sx, isset($sicht[$f]) ? $sicht[$f] : '');
    }
    return $sicht;
}

/** Das Merkmal am beanstandeten Feld: rot umrandet und fuer Vorleseprogramme markiert. */
function cam_markierung($feld)
{
    $e = cam_eingaben_aktiv();
    return in_array((string) $feld, $e['falsch'], true) ? ' class="sm-beanstandet" aria-invalid="true"' : '';
}

/* ==================================================================
 * Erreichbarkeit, Stoerungszaehler und Herzschlag
 *
 * OK sagt nur, dass eine Adresse eingetragen ist - die Kamera kann seit Tagen
 * stromlos sein. Und wer nur bei Aenderungen sendet, hoert bei einer Stoerung
 * einfach auf: die zuletzt gesendeten Werte bleiben im Broker stehen, und in
 * Loxone sieht ein toter Dienst genauso aus wie ein ruhiges Haus.
 *
 * Der Zustand liegt im Datenverzeichnis, nicht unter /tmp: auf dem LoxBerry
 * ist /tmp eine RAM-Scheibe, und nach jedem Neustart stuende der Zaehler
 * wieder auf 0 - eine Kamera, die seit Tagen schweigt, saehe dann aus wie
 * eine, die gerade eben noch antwortete.
 * ================================================================== */

/**
 * Eine JSON-Datei lesen, die es auch noch nicht geben darf.
 *
 * Bis 1.9.7 stand hier dreimal  @json_decode(@file_get_contents(...))  - das
 * @ schaltet die ANZEIGE ab, nicht den Fehler. Auf einer frischen Anlage
 * standen deshalb bei jedem Seitenaufbau drei Warnungen im Protokoll des
 * Webservers, und ein eigener Fehler-Aufnehmer sieht sie ohnehin.
 */
function cam_json_lesen($pfad)
{
    if (!is_file($pfad)) {
        return array();
    }
    $roh = @file_get_contents($pfad);
    if ($roh === false || trim((string) $roh) === '') {
        return array();
    }
    $d = json_decode((string) $roh, true);
    return is_array($d) ? $d : array();
}

/**
 * Eine Meldung ins Benachrichtigungszentrum von LoxBerry.
 *
 * Der Hausweg dafuer ist notify_ext() aus libs/phplib/loxberry_log.php; im
 * Bestand benutzen ihn unter anderem APC-UPS und Bewaesserung. Die Wache auf
 * function_exists() gehoert dazu: die Funktion steckt in einer Bibliothek,
 * die nicht in jeder LoxBerry-Fassung dasselbe bietet, und ein @ hilft gegen
 * "undefined function" nicht.
 *
 * $schwere nach der Skala von LoxBerry: 3 = Fehler, 4 = Warnung, 6 = Hinweis.
 */
function cam_melden($schwere, $text)
{
    $p = cam_paths();
    if ($p['lbhome'] === '') {
        return false;
    }
    $sdk = $p['lbhome'] . '/libs/phplib/loxberry_log.php';
    if (!is_file($sdk)) {
        return false;
    }
    require_once $p['lbhome'] . '/libs/phplib/loxberry_system.php';
    require_once $sdk;
    if (!function_exists('notify_ext')) {
        return false;
    }
    $s = (int) $schwere;
    if ($s < 1 || $s > 7) { $s = 4; }
    /* bis 1.9.34: das erste Laden des SDK laeuft hier im Bereich dieser Funktion, loxberry_system.php setzt dabei $p (Zeile 18). Danach war $p['plugin'] leer,
     * notify_ext() verwarf die Meldung ("Notification: Missing parameters" auf stderr), und im Cron war es immer das erste Laden. */
    $p = cam_paths();
    return meld_glocke(array(
        'PACKAGE'  => $p['ordner'],
        'NAME'     => 'ACTi Kamera',
        'MESSAGE'  => (string) $text,
        'SEVERITY' => $s,
    ), cam_paths()['datadir']);
}

function cam_zustandsdatei($id = 1)
{
    return cam_kdatei($id, 'betrieb', 'json');
}

/**
 * Der Herzschlag gehoert zum PLUGIN, nicht zu einer Kamera - der Minutentakt
 * laeuft einmal, gleich wie viele Kameras eingerichtet sind. Er liegt deshalb
 * in einer eigenen Datei und nicht in der Zustandsdatei von Kamera 1.
 */
function cam_herzdatei()
{
    return cam_datadir() . '/herzschlag.json';
}

function cam_betrieb($id = 1, $datei = null)
{
    $d = json_decode(meld_merker_lesen($datei === null ? cam_zustandsdatei($id) : $datei), true);
    $d = is_array($d) ? $d : array();
    $d += array('erreichbar' => -1, 'fehler' => 0, 'geprueft' => '', 'grund' => '');
    return $d;
}

/** Die Schluessel der Sprachansagen in der Hauptkonfiguration. */
function cam_ansage_schluessel()
{
    return array('tts', 'ansage_regeln', 'ansage_haken', 'meldung', 'ansage_token_herkunft', 'ansage_aus_datei');
}

/** Die Vorgaben: nie gesetzt = ab Werk EIN. Ein gespeicherter Block bleibt, auch 'aus'. */
function cam_ansage_vorgaben()
{
    return array('tts' => ansage_werk_block(), 'ansage_regeln' => ansage_regeln_vorgaben(), 'ansage_haken' => array('kamera' => 1), 'meldung' => meld_vorgaben(cam_meld_haken_vorgabe(), cam_meld_haken_vorgabe()), 'ansage_token_herkunft' => array(), 'ansage_aus_datei' => 0, 'schaubild' => schaubild_vorgaben());
}

/** Wertpruefung fuer die Sprachansagen: null = nicht meine Schluessel, sonst tauglich ja/nein. */
function cam_ansage_wert($k, $w)
{
    if (!in_array((string) $k, cam_ansage_schluessel(), true)) { return null; }
    if ((string) $k === 'meldung') { return !meld_block_pruefen($w, cam_ansage_anlaesse()); }     // 1.9.48
    $g = '';
    switch ((string) $k) {
        case 'tts':
            return is_array($w) && ansage_wert_pruefen($w, $g, cam_ansage_modi()) !== null;
        case 'ansage_regeln':
            return is_array($w) && ansage_regeln_wert($w, $g) !== null;
        case 'ansage_haken':
            if (!is_array($w)) { return false; }
            foreach ($w as $a => $v) {
                if (!array_key_exists($a, array('kamera' => 1)) || !in_array($v, array(0, 1, '0', '1'), true)) { return false; }
            }
            return true;
        case 'ansage_token_herkunft':
            return is_array($w);
        case 'ansage_aus_datei':
            return in_array($w, array(0, 1, '0', '1'), true);
    }
    return false;
}

/**
 * Die Hauptkonfiguration. Liegt eine ansage.json aus einer Probe vom 01.11., wird sie EINMAL uebernommen (Vermerk ansage_aus_datei) und bleibt liegen.
 */
function cam_ansage_cfg()
{
    $c = cam_config();
    if (empty($c['ansage_aus_datei'])) {
        $f = rtrim(dirname(cam_paths()['config']), '/') . '/ansage.json';
        if (is_file($f)) {
            $d = json_decode((string) @file_get_contents($f), true);
            if (is_array($d)) {
                foreach (array('tts', 'ansage_regeln', 'ansage_haken', 'ansage_token_herkunft') as $k) {
                    if (array_key_exists($k, $d) && cam_ansage_wert($k, $d[$k]) === true) { $c[$k] = $d[$k]; }
                }
            }
            $c['ansage_aus_datei'] = 1;
            cam_ansage_cfg_schreiben($c);
        }
    }
    return $c;
}

function cam_ansage_cfg_schreiben(array $cfg)
{
    return cam_config_save($cfg);
}

/** Die Ausgabearten dieser Linie. */
function cam_ansage_modi()
{
    return array_values(array_diff(ansage_modi(), array('audioserver')));
}

/** Der Block tts: gespeichert bleibt, auch 'aus'; ungueltig gilt als 'aus'. */
function cam_tts($cfg = null)
{
    if ($cfg === null) { $cfg = cam_ansage_cfg(); }
    return ansage_block_oder_aus(isset($cfg['tts']) ? $cfg['tts'] : ansage_werk_block(), cam_ansage_modi());
}

/** Der Kontext des Moduls. */
function cam_ansage_k()
{
    $d = cam_paths()['datadir'];
    return array(
        'port' => ansage_webport(ansage_lbhome() . '/config/system/general.json'),
        'home' => ansage_lbhome(),
        'kopf' => array('User-Agent: LoxBerry ACTi Kamera'),
        'ordner' => @is_dir($d) ? $d : '',
        't' => function ($s) { return cam_t($s); },
        'werk' => ansage_werk_modus(),
    );
}

/** Die Anlaesse: Name => Beschriftung. */
function cam_ansage_anlaesse()
{
    return array('kamera' => cam_t('ANSAGEPLUGIN.L_KAMERA'));
}

/** Ist der Haken dieses Anlasses gesetzt? Fehlt er, gilt die Vorgabe der Linie. */
/** 1.9.48: Will die Ansage ODER die Meldung an SignalBot diesen Anlass? So legt die Erkennung ihn fuer beide Wege hin;
 * cam_ansage_senden() trennt sie wieder (cam_meld_nur_ansage()). */
function cam_ansage_anlass_an($a, $cfg = null)
{
    if ($cfg === null) { $cfg = cam_ansage_cfg(); }
    return cam_ansage_anlass_sprache($a, $cfg) || meld_anlass_an(cam_meld_block($cfg), (string) $a);
}

/** Ist der Haken dieses Anlasses fuer die ANSAGE gesetzt? (bis 1.9.48 hiess das cam_ansage_anlass_an()) */
function cam_ansage_anlass_sprache($a, $cfg = null)
{
    if ($cfg === null) { $cfg = cam_ansage_cfg(); }
    $h = (isset($cfg['ansage_haken']) && is_array($cfg['ansage_haken'])) ? $cfg['ansage_haken'] : array();
    $v = array('kamera' => 1);
    return !empty(array_key_exists($a, $h) ? $h[$a] : (isset($v[$a]) ? $v[$a] : 0));
}

/** Die Eingaben nach einer Beanstandung bis zur naechsten Seite aufheben, nie ein Sprechtoken. */
function cam_ansage_eingaben($setzen = null)
{
    $f = cam_paths()['datadir'] . '/ansage_eingaben.json';
    if (is_array($setzen)) {
        cam_datei_schreiben($f, (string) json_encode(array('zeit' => time(), 'felder' => $setzen)), 0600);
        return $setzen;
    }
    clearstatcache(true, $f);
    if (!is_file($f)) { return array(); }
    $d = json_decode((string) @file_get_contents($f), true);
    @unlink($f);
    return is_array($d) && isset($d['zeit'], $d['felder']) && is_array($d['felder']) && abs(time() - (int) $d['zeit']) <= 120 ? $d['felder'] : array();
}

/** Das Formular lesen und speichern: array(gelungen, Fehlertexte, Hinweise). */
function cam_ansage_post(array $post)
{
    $cfg = cam_ansage_cfg();
    $k = cam_ansage_k();
    $m = array();
    $b = array();
    $h = array();
    $neu = ansage_formular_lesen($post, cam_tts($cfg), $m, $b, array('modi' => cam_ansage_modi(), 'ziele' => true, 'token_vor_ort' => true, 'aus_gewinnt' => true), $k, $h);
    list($r, $hk) = ansage_regeln_formular($post, cam_ansage_regeln($cfg), cam_ansage_anlaesse(), $m, $b, $k);
    // 1.9.48: der Block 'Meldungen an SignalBot' (eine Beanstandung haelt das ganze Formular an, wie die Regeln)
    $meld = meld_formular_lesen($post, array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, cam_ansage_anlaesse(), $m, $b, cam_meld_k(), cam_meld_haken_vorgabe());
    if ($m) {
        $t = array();
        foreach ($m as $x) { $t[] = $x['text']; }
        $e = array('_bean' => array_values($b));
        foreach ($post as $n => $w) {
            if (strncmp((string) $n, 'tts_', 4) === 0 || strncmp((string) $n, 'ansage_', 7) === 0 || strncmp((string) $n, 'meld_', 5) === 0) {
                if (strpos((string) $n, 'token') === false) { $e[$n] = $w; }
            }
        }
        cam_ansage_eingaben($e);
        return array(false, $t, array());
    }
    $cfg['tts'] = $neu;
    // 1.9.38: ein eingetipptes oder geloeschtes Sprechtoken ist nicht mehr vom Nachbarn; bis 1.9.37 ueberschrieb es der naechste Abgleich.
    $cfg['ansage_token_herkunft'] = ansage_token_herkunft_formular($post, isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array());
    $cfg['ansage_regeln'] = $r;
    $cfg['ansage_haken'] = $hk;
    $cfg['meldung'] = $meld;
    $t = array();
    foreach ($h as $x) { $t[] = $x['text']; }
    return array(cam_ansage_cfg_schreiben($cfg), array(), $t);
}

/** Der Abschnitt im Reiter Einstellungen, eigenes Formular. $felder: die versteckten Felder (Formularmerkmal, Reiter). Nach einer Beanstandung traegt er das Eingetippte. */
function cam_ansage_form_html($felder)
{
    $cfg = cam_ansage_cfg();
    $k = cam_ansage_k();
    $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
    $ein = cam_ansage_eingaben();
    $bean = isset($ein['_bean']) && is_array($ein['_bean']) ? $ein['_bean'] : array();
    $h = array(
        'w' => function ($n, $g) use ($ein) { return (isset($ein[$n]) && is_string($ein[$n])) ? $ein[$n] : $g; },
        'm' => function ($n) use ($bean) { return in_array($n, $bean, true) ? ' class="sm-beanstandet"' : ''; },
        'c' => function ($n, $g) use ($ein) { return $ein ? !empty($ein[$n]) : (bool) $g; },
    );
    $o = array();
    $o[] = '<h2>' . $e(cam_t('ANSAGEPLUGIN.H')) . '</h2>';
    $o[] = '<form action="index.php" method="post" autocomplete="off">' . $felder;
    $o[] = ansage_formular_html(cam_tts($cfg), $h + array('modi' => cam_ansage_modi(), 'ziele' => true, 'ziele_post' => isset($ein['tts_ziel_art']) ? $ein : null), $k);
    $o[] = ansage_regeln_html(cam_ansage_regeln($cfg), isset($cfg['ansage_haken']) && is_array($cfg['ansage_haken']) ? $cfg['ansage_haken'] : array('kamera' => 1), cam_ansage_anlaesse(), $h + array('token_vor_ort' => true), $k);
    // 1.9.48: Statusmeldungen an SignalBot (gemeinsames Modul meldung.php), im selben Formular
    $o[] = '<h3>' . $e(cam_t('SIGNALMELDUNG.TITEL')) . '</h3>';
    $o[] = meld_formular_html(cam_meld_block($cfg), cam_ansage_anlaesse(), $h, cam_meld_k());
    list(, $meld_lage) = meld_pruefzeile(cam_meld_block($cfg), cam_meld_bean($cfg), cam_meld_k());
    $o[] = '<div class="sm-hilfe">' . $e(cam_t('SIGNALMELDUNG.F_TEST') . ' ' . $meld_lage) . '</div>';
    $o[] = '<div class="sm-knopfreihe"><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="ansage_speichern" value="1">' . $e(cam_t('ANSAGEPLUGIN.K_SPEICHERN')) . '</button>';
    $o[] = '<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="ansage_test" value="1">' . $e(cam_t('ANSAGEPLUGIN.K_TEST')) . '</button></div>';
    $o[] = '<div class="sm-knopfreihe"><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="meld_test" value="1">' . $e(cam_t('SIGNALMELDUNG.K_TEST')) . '</button></div>';     // 1.9.48
    $o[] = '</form>';
    $o[] = cam_ansage_lage_html($cfg);
    return implode("\n", $o) . "\n";
}

/** Die Testansage (der Knopf spricht immer). Rueckgabe: array(gesendet, Grund). */
function cam_ansage_test()
{
    $k = cam_ansage_k();
    cam_ansage_token_pflegen();
    $r = ansage_testansage(cam_ansage_vor_ort(), $k);
    cam_log('Testansage: ' . ansage_kurz($r));
    return array($r['stand'] === 1, $r['stand'] === 1 ? '' : ansage_kennung_text($r['kennung'], $k));
}

/* ---------------- Sprachansagen: Regeln aus dem Stamm (1.9.35, Welle S2, Stamm sprachausgabe.php 1.3.2) ----------------
 *
 * Nachtruhe, Sperre und Schalter "Ansagen aus" stehen im Stamm. Ab Werk EIN: ansage_werk_block() in den Vorgaben, also nur fuer einen
 * nie gespeicherten Block; ein gespeicherter bleibt, auch 'aus'. Ein Minutenlauf und ein Dienst sprechen nie selbst: Sie legen den Anlass
 * in <Daten>/ansage_warte.json, ein abgekoppelter Sender (php -r, eigene Sperre) spricht und wartet auf die Lautsprecher.
 */

/** So alt darf ein wartender Anlass werden (nach einem Update oder Hang wird nichts Aufgestautes angesagt). */
if (!defined('CAM_ANSAGE_HOECHSTALTER')) { define('CAM_ANSAGE_HOECHSTALTER', 600); }

/** Die Regeln: gespeichert und gueltig, sonst aus einer alten Einstellung dieser Linie, sonst die Vorgabe (mit Nachtruhe). */
function cam_ansage_regeln($cfg = null)
{
    if ($cfg === null) { $cfg = cam_ansage_cfg(); }
    $g = '';
    if (isset($cfg['ansage_regeln'])) {
        $r = ansage_regeln_wert($cfg['ansage_regeln'], $g);
        return $r === null ? ansage_regeln_vorgaben() : $r;
    }
    $r = ansage_regeln_vorgaben();
    $p = ansage_regeln_wert($r, $g);
    return $p === null ? ansage_regeln_vorgaben() : $p;
}

/** Die Warteliste unter einer Dateisperre aendern: $fn(Liste) -> array(neue Liste, Ergebnis). */
function cam_ansage_warte($fn)
{
    $d = cam_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $h = meld_auf($d . '/ansage_warte.json');
    if ($h === null) { return null; }
    $alt = json_decode((string) stream_get_contents($h), true);
    list($neu, $erg) = call_user_func($fn, is_array($alt) ? $alt : array());
    meld_fuellen($h, $neu);
    fclose($h);
    return $erg;
}

/**
 * Anlaesse hinlegen und den Sender starten; wartet auf nichts. $l: Eintraege fuer ansage_regel_sprechen() (schluessel, text, dringend,
 * sperre_min, nur_nach). Wartet die Stoerung noch, deren Ende hier kommt, entfallen beide. Die Schale schliesst vor dem exec jede Deskriptor-Nummer ueber 2, sonst erbte der Sender die Sperren des Rufers.
 */
function cam_ansage_legen(array $l, $jetzt = null)
{
    if (!$l) { return 'nichts'; }
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    cam_ansage_warte(function ($alt) use ($l, $jetzt) {
        foreach ($l as $e) { $alt[] = $e + array('zeit' => $jetzt); }
        return array(array_slice($alt, -50), null);
    });
    $php = cam_php_cli();
    $befehl = 'for f in /proc/$$/fd/*; do n=${f##*/}; [ "$n" -gt 2 ] 2>/dev/null && eval "exec $n>&-"; done; '
            . 'exec ' . escapeshellarg($php) . ' -r ' . escapeshellarg('chdir(dirname($argv[1])); $_SERVER["SCRIPT_FILENAME"] = $_SERVER["PHP_SELF"] = $argv[1]; require $argv[1]; cam_ansage_senden();') . ' -- ' . escapeshellarg(__FILE__);
    $aus = array();
    $rc = 1;
    @exec('bash -c ' . escapeshellarg($befehl) . ' </dev/null >/dev/null 2>&1 &', $aus, $rc);
    return $rc === 0 ? 'gestartet' : 'kein_start';
}

/** Das Sprechtoken aus Alexa-NG und Chromecast4lox uebernehmen (Stamm 1.3.1). Schreibt NUR bei einer Aenderung, nennt nie das Token. */
function cam_ansage_token_pflegen($cfg = null)
{
    if ($cfg === null) { $cfg = cam_ansage_cfg(); }
    list($neu, $her2, $g) = ansage_token_abgleich(cam_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), cam_ansage_k());
    if (!$g) { return false; }
    $cfg = cam_ansage_cfg();
    $cfg['tts'] = $neu;
    $cfg['ansage_token_herkunft'] = $her2;
    if (!cam_ansage_cfg_schreiben($cfg)) { return false; }
    cam_log('Ansage: Sprechtoken uebernommen (' . implode(', ', $g) . ').');
    return true;
}

/** Der Block fuer Testansage und Pruefzeile: uebernommene Token aufgeloest. Nur im Speicher. */
function cam_ansage_vor_ort($cfg = null)
{
    if ($cfg === null) { $cfg = cam_ansage_cfg(); }
    return ansage_tafel_einreihen(ansage_token_fuer_lauf(cam_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), cam_ansage_k()), cam_ansage_regeln($cfg), cam_ansage_k(), true);     // Stamm 1.4.0: die Tafel, wenn sie bereitsteht
}

/** Der Block fuer die Pruefzeile: nur die eingerichteten Ziele; ist keines eingerichtet, sagt die Zeile "aus" statt eines Kreuzes. */
function cam_ansage_pruefblock($cfg = null)
{
    if ($cfg === null) { $cfg = cam_ansage_cfg(); }
    $t = cam_tts($cfg);
    if ($t['mode'] === 'aus') { return $t; }
    list($b) = ansage_ziele_bereit(cam_ansage_vor_ort($cfg), cam_ansage_k());
    if ($b === null) { $t['mode'] = 'aus'; return $t; }
    return $b;
}

/** Die Lage im Reiter Test: Ziele, Nachtruhe, Schalter. Nur im geoeffneten Reiter (der Schalter fragt den Broker). */
function cam_ansage_lage_html($cfg = null)
{
    if ($cfg === null) { $cfg = cam_ansage_cfg(); }
    $k = cam_ansage_k();
    $o = array();
    foreach (ansage_regel_lage(cam_tts($cfg), cam_ansage_regeln($cfg), $k, true) as $z) {
        $o[] = '<div class="sm-hilfe">' . htmlspecialchars((string) $z[1], ENT_QUOTES, 'UTF-8') . '</div>';
    }
    return implode("\n", $o) . "\n";
}

/** Die Felder der Regeln fuer die Einmalmeldung (X-2). */
function cam_ansage_regel_felder(array $anlaesse = array())
{
    return ansage_regeln_x2_felder($anlaesse);
}

/**
 * Im Vorgang sprechen, wo der Rufer das Ergebnis braucht (Antwort an Loxone, Befehl): Regeln aus dem Stamm mit "dringend, ohne Sperre" - es zaehlt nur der Schalter.
 * Schalter gesetzt: stand -1, Kennung SCHALTER. Nichts bereit oder Original-Audioserver: wie bisher ansage_sprechen(), damit die Antwort sagt, was fehlt.
 */
function cam_ansage_direkt($text, array $e = array(), $tts = null)
{
    $conf = cam_ansage_cfg();
    $k = cam_ansage_k();
    $t = $tts === null ? cam_tts($conf) : $tts;
    $a = ansage_regel_sprechen(array($e + array('schluessel' => 'direkt', 'text' => (string) $text, 'dringend' => true, 'sperre_min' => 0)), $t, cam_ansage_regeln($conf), $k);
    if ($a['r'] !== null) { return $a['r']; }
    if ($a['regel'] === 'SCHALTER') {
        return array('stand' => -1, 'kennung' => 'SCHALTER', 'art' => isset($t['mode']) ? (string) $t['mode'] : '-', 'http' => 0, 'zeile' => '', 'zeichen' => 0);
    }
    return ansage_sprechen((string) $text, $t, $k);
}

/**
 * Der Sender: eigene Sperre, nimmt die Warteliste und spricht nach den Regeln. "aus" und "kein Ziel eingerichtet" hinterlassen keine Zeile;
 * ein gescheitertes Ziel genau eine je Aenderung (ab Werk EIN darf kein Protokoll vollaufen). Text und Token stehen nie im Protokoll.
 */
function cam_ansage_senden($jetzt = null, $noch = 20)
{
    $d = cam_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $fh = @fopen(meld_ort($d . '/ansage_senden.lock'), 'c');
    if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) { return 'laeuft'; }
    $erg = 'nichts';
    $l = cam_ansage_warte(function ($alt) { return array(array(), $alt); });
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $frisch = array();
    foreach (is_array($l) ? $l : array() as $e) {
        if (is_array($e) && isset($e['zeit']) && abs($jetzt - (int) $e['zeit']) <= CAM_ANSAGE_HOECHSTALTER) { $frisch[] = $e; }
    }
    $frisch = meld_ueberholt($frisch);
    if ($frisch) {
        $conf = cam_ansage_cfg();
        cam_ansage_token_pflegen($conf);
        $conf = cam_ansage_cfg();
        cam_meld_senden($frisch, $conf);     // 1.9.48: dieselben Anlaesse an SignalBot (eigene Haken)
        $frisch = cam_meld_nur_ansage($frisch, $conf);     // die Ansage nur mit ihrem eigenen Haken
        $a = ansage_regel_sprechen($frisch, cam_tts($conf), cam_ansage_regeln($conf), cam_ansage_k());
        $erg = $a['regel'] !== '' ? $a['regel'] : 'gesprochen';
        if ($a['r'] !== null) {
            $merk = $d . '/ansage_lage.txt';
            $lage = $a['r']['stand'] === 1 ? 'gesprochen' : ansage_kurz($a['r']);
            if ($a['r']['stand'] === 1 || (string) @file_get_contents($merk) !== $lage) { cam_log('Ansage: ' . ansage_regel_kurz($a)); }
            @file_put_contents($merk, $lage);
        } elseif (!in_array($a['regel'], array('AUS', 'KEIN_ZIEL', 'KEIN_TEXT'), true)) {     // KEIN_TEXT: alles war nur fuer SignalBot
            cam_log('Ansage entfaellt: ' . ansage_regel_kurz($a));
        }
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    // was waehrend des Sendens dazukam, traf auf die Sperre
    if ($noch > 0 && cam_ansage_warte(function ($alt) { return array($alt, count($alt)); })) { cam_ansage_senden($jetzt, $noch - 1); }
    return $erg;
}

/** Der LoxBerry faehrt noch hoch: Eine fehlende Antwort beweist nichts. */
function cam_anlauf()
{
    $l = gesund_laufzeit();
    return $l >= 0 && $l < GESUND_HOCHFAHREN;
}

/** Gilt die Kamera als ausgefallen? Dieselbe Frage fuer Meldung und Healthcheck. */
function cam_stumm(array $z)
{
    return !empty($z['gemeldet']) || (int) (isset($z['folge']) ? $z['folge'] : $z['fehler']) >= 3;
}

/**
 * Antwortet die Kamera? Ein leichter Abruf ueber die System-Schnittstelle,
 * der kein Bild laedt.
 *
 * Der Zaehler wird nur zurueckgesetzt, wenn wirklich etwas Verwertbares kam -
 * eine Anlage, die brav HTTP 200 mit einer leeren Huelle antwortet, zaehlt
 * sonst als "geht wieder".
 */
function cam_erreichbarkeit($id = 1)
{
    $cfg = cam_kcfg($id);
    $z = cam_betrieb($id);
    if (trim((string) $cfg['host']) === '') {
        $z['erreichbar'] = -1;
        $z['folge'] = $z['gemeldet'] = 0;
        $z['grund'] = 'keine Adresse eingetragen';
        cam_betrieb_schreiben($z, $id);
        return $z;
    }
    $adresse = substr(md5(trim((string) $cfg['host'])), 0, 8);
    if (isset($z['adresse']) && $z['adresse'] !== $adresse) { $z['folge'] = $z['gemeldet'] = 0; }     // eine andere Kamera an dieser Nummer
    $z['adresse'] = $adresse;
    $gemeldet = isset($z['gemeldet']) ? !empty($z['gemeldet']) : (int) $z['fehler'] >= 3;
    $folge = isset($z['folge']) ? (int) $z['folge'] : (int) $z['fehler'];
    $seit = time() - (int) strtotime((string) $z['geprueft']);
    if (cam_anlauf() || $seit < 0 || $seit > max(600, 180 * (int) $cfg['pruef_minuten'])) { $folge = 0; }
    list($antwort, $code, $err) = cam_system('GET_MODEL', $id);
    $gut = ($antwort !== false && $code < 400 && trim((string) $antwort) !== '');
    $z['erreichbar'] = $gut ? 1 : 0;
    $z['fehler'] = $gut ? 0 : ((int) $z['fehler'] + 1);
    $z['folge'] = $gut || cam_anlauf() ? 0 : $folge + 1;
    $melden = !$gut && !$gemeldet && $z['folge'] >= 3;
    $z['gemeldet'] = $melden || ($gemeldet && !$gut) ? 1 : 0;
    $z['geprueft'] = date('c');
    $z['grund'] = $gut ? '' : ($err !== '' ? $err : 'HTTP ' . (int) $code);
    $z['wechsel'] = cam_wechsel_fort(isset($z['wechsel']) ? $z['wechsel'] : array(), (int) $z['erreichbar'], time());
    cam_betrieb_schreiben($z, $id);
    if (!$gut) {
        cam_log(cam_kname($id) . ' antwortet nicht (' . $z['fehler']
            . '. Versuch in Folge): ' . $z['grund']);
    }
    /* Genau EINMAL melden, beim dritten Fehlschlag in Folge - nicht bei jedem.
       Ein einzelner Aussetzer ist keine Meldung wert, und eine Meldung je
       Minute waere eine Belaestigung. Beim ersten Erfolg danach kommt die
       Entwarnung, damit niemand nach einer Stoerung sucht, die vorbei ist.
       'folge' zaehlt nur Fehlschlaege, die eng genug aufeinander folgen und
       nicht ins Hochfahren fallen; 'fehler' (an Loxone) zaehlt alle. */
    $an = cam_ansage_anlass_an('kamera');
    $weg = cam_meld_nachholen('kamera|' . $id, !$an ? 0 : ($melden ? 2 : $z['gemeldet']), time());
    if ($an && ($melden || $weg !== '')) {
        cam_ansage_legen(array(array('schluessel' => 'kamera|' . $id, 'text' => sprintf(cam_t('ANSAGEPLUGIN.SATZ_AUS'), cam_kname($id))) + ($weg === '' ? array() : array('weg' => $weg))));
    }
    if ($melden) {
        cam_melden(3, cam_kname($id) . ' antwortet seit drei Pruefungen nicht mehr: '
            . $z['grund']);
    }
    if ($gut && $gemeldet) {
        cam_melden(6, cam_kname($id) . ' antwortet wieder.');
        if ($an) {     // 1.9.35: nur, wenn die Stoerung gesprochen hat
            cam_ansage_legen(array(array('schluessel' => 'wieder|' . $id, 'text' => sprintf(cam_t('ANSAGEPLUGIN.SATZ_WIEDER'), cam_kname($id)), 'nur_nach' => 'kamera|' . $id)));
        }
    }
    return $z;
}

/** Wann die Kamera ausfiel und wiederkam: array(array(Unixzeit, 1|0), ...), zwei Tage und der Stand davor. */
function cam_wechsel_fort($w, $jetzt_da, $ts)
{
    $w = is_array($w) ? array_values(array_filter($w, 'is_array')) : array();
    $letzter = $w ? end($w) : null;
    if ($letzter === null || (int) $letzter[1] !== $jetzt_da) { $w[] = array($ts, $jetzt_da); }
    while (count($w) > 1 && ((int) $w[1][0] < $ts - 172800 || count($w) > 200)) { array_shift($w); }
    return $w;
}

function cam_betrieb_schreiben(array $z, $id = 1)
{
    $js = json_encode($z);
    if ($js !== false) {
        meld_merker_schreiben(cam_zustandsdatei($id), $js);
    }
}

/** Die Pruefung ist abgeschaltet: still vergessen, was gemeldet war. Faellt die Kamera danach aus, wird neu gemeldet. */
function cam_betrieb_still($id)
{
    $z = cam_betrieb($id);
    if (cam_stumm($z)) { cam_betrieb_schreiben(array('folge' => 0, 'gemeldet' => 0) + $z, $id); }
}

/** Fiel eine Stoerung in die Sperre und haelt sie an: die Wege, auf denen sie jetzt noch einmal zu legen ist (meld_nachholen()). */
function cam_meld_nachholen($s, $stand, $jetzt)
{
    if (!function_exists('meld_nachholen')) { return ''; }
    $d = cam_paths()['datadir'];
    return meld_nachholen($s, $stand, $jetzt, $d, function () use ($d, $s) {
        $c = cam_ansage_cfg();
        $a = strtok($s, '|');
        return array('block' => cam_meld_block($c), 'm' => cam_meld_block($c)['sperre_min'], 'a' => cam_ansage_regeln($c)['sperre_min'], 'ordner' => $d,
            'ansage' => cam_ansage_anlass_sprache($a, $c) && ansage_hoerbar(cam_tts($c), cam_ansage_regeln($c), cam_ansage_k()));
    });
}

/** Den Herzschlag setzen - unabhaengig davon, ob MQTT ueberhaupt an ist. */
function cam_herzschlag()
{
    $jetzt = date('c');
    /* Seit 1.9.30 (Welle Bild 20, Entwurf Welle 20 ac E3) zaehlt daneben ein Laufzaehler 0-999 je Takt eins
       weiter (cam_herzzaehler()). HERZ allein traegt fuer eine Analogwertvalidierung in Loxone nicht: der Takt
       laeuft auf der vollen Minute, HERZ = gerundete Minuten seit dem letzten Lauf steht bei gesunder Anlage
       dauerhaft auf 0 oder 1 - "aendert sich nicht" hiesse dort nichts. Der Zaehler wechselt in JEDEM Lauf;
       steht der LoxBerry oder der Minutentakt, bleibt er stehen. */
    $alt = cam_herzzaehler();
    $zaehler = $alt < 0 ? 0 : ($alt + 1) % 1000;
    $js = json_encode(array('herz' => $jetzt, 'zaehler' => $zaehler));
    meld_merker_schreiben(cam_herzdatei(), (string) $js);
    return $jetzt;
}

/** Der Herzschlag, aus dem Ersatz, solange der Archivordner nicht beschreibbar ist; schreibt nichts. */
function cam_herz_lesen($datei)
{
    $ersatz = meld_merker_ersatz($datei);
    return cam_json_lesen(is_file($ersatz) ? $ersatz : $datei);
}

/** Wann lief der Minutentakt zuletzt? '' = noch nie. */
function cam_herzstand()
{
    $d = cam_herz_lesen(cam_herzdatei());
    return isset($d['herz']) ? (string) $d['herz'] : '';
}

/**
 * Lebenszeichen des Minutentakts fuer den Miniserver (Feld ZAEHLER, seit 1.9.30, Welle Bild 20; Entwurf Welle 20
 * ac, E3): 0 bis 999, eins weiter je Lauf, laeuft um; -1, wenn der Minutentakt noch nie lief (oder vor dem
 * ersten Lauf nach dem Update - herzschlag.json einer Vorfassung traegt nur 'herz'). Pluginweit wie HERZ, nur
 * bei Kamera 1; ueber MQTT geht derselbe Zaehler seit 1.9.32 als Thema "zaehler" (cam_mqtt_lebenszeichen(),
 * klein geschrieben, damit HTTP-Feld und MQTT-Thema nicht verwechselt werden). Steht in der Statuszeile direkt hinter
 * HERZ (bei einer Kamera ganz hinten) - kein bestehender Suchtext aendert sich (fuehrendes Semikolon).
 */
function cam_herzzaehler()
{
    $d = cam_herz_lesen(cam_herzdatei());
    if (!isset($d['zaehler']) || !is_int($d['zaehler']) || $d['zaehler'] < 0 || $d['zaehler'] > 999) {
        return -1;
    }
    return $d['zaehler'];
}

/* ---------------- Kamera-Zugriff ---------------- */

/**
 * Wo liegen die Aufnahmen?
 *
 * NICHT unter data/plugins/<ordner>/ - der LoxBerry-Installer entfernt dieses
 * Verzeichnis vor jedem postinstall.sh vollstaendig. Gemessen mit einem
 * Pruefstand, der genau diesen Schritt nachbildet: 7 Aufnahmen vorher, 0
 * danach. Deshalb liegt das Archiv DANEBEN, so wie die Zweitschrift der
 * Konfiguration eine Ebene ueber ihrem Verzeichnis liegt.
 *
 * Ein eigener Ort laesst sich einstellen (USB-Platte, Netzlaufwerk). Er wird
 * nur genommen, wenn er sich wirklich anlegen und beschreiben laesst - sonst
 * bliebe die Anlage ohne Aufnahmen, und niemand wuesste warum.
 */
function cam_datadir()
{
    static $gemerkt = null;
    if ($gemerkt !== null) {
        return $gemerkt;
    }
    $p = cam_paths();
    $ziel = $p['archiv'];
    $cfg = cam_config();
    $eigen = trim((string) $cfg['archiv_pfad']);
    if ($eigen !== '') {
        if (!is_dir($eigen)) {
            @mkdir($eigen, 0775, true);
        }
        if (is_dir($eigen) && is_writable($eigen)) {
            $ziel = rtrim($eigen, '/');
        } else {
            cam_log('Der eingestellte Archivordner ist nicht beschreibbar, es gilt ' . $ziel . ': ' . $eigen);
        }
    }
    foreach (array($ziel, $ziel . '/bilder', $ziel . '/clips', $ziel . '/timelapse') as $d) {
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
    }
    $gemerkt = $ziel;
    return $ziel;
}

/**
 * Nur die Zeichen ersetzen, die eine Abfragezeichenkette zerreissen wuerden.
 * WICHTIG: Die ACTi-CGI dekodiert ihre Parameter NICHT prozentweise - ein
 * vollstaendiges rawurlencode() macht aus einem Passwort mit Sonderzeichen
 * einen anderen String und die Kamera antwortet "ERROR: not authorized".
 */
function cam_q($wert)
{
    return strtr((string) $wert, array('%' => '%25', '&' => '%26', '=' => '%3D',
                                       '#' => '%23', '+' => '%2B', ' ' => '%20'));
}

/**
 * Zugangsdaten in einer Adresse fuer ein FORMULARFELD maskieren (U6, B8).
 *
 * Bis 1.9.22 stand das Kamerakennwort aus der Schnappschuss-URL (PWD=...) und
 * aus der RTSP-Adresse (rtsp://user:pass@...) woertlich im HTML der Seite -
 * Seitenquelltext, Verlauf, Bildschirmfoto. Angezeigt wird jetzt die Maske;
 * cam_zugang_entmaske() setzt beim Speichern den gespeicherten Wert wieder
 * ein. Anders als cam_maske() ohne Laengenangabe: der Wert geht zurueck ins
 * Formular und muss wiedererkannt werden.
 */
define('CAM_MASKE', '********');

function cam_zugang_maske($s)
{
    $s = (string) $s;
    $s = preg_replace('/(PWD=)[^&]+/i', '${1}' . CAM_MASKE, $s);
    $s = preg_replace('#^([a-z][a-z0-9+.\-]*://[^:/@]*):[^@/]+@#i', '${1}:' . CAM_MASKE . '@', $s);
    return (string) $s;
}

/**
 * Die Maske aus einem zurueckgeschickten Feld wieder durch den gespeicherten
 * Wert ersetzen. Unveraendert zurueckgeschickt heisst unveraendert; wer nur
 * einen anderen Teil der Adresse aendert, behaelt das Kennwort. Wer ein neues
 * Kennwort will, ersetzt die Sterne.
 */
function cam_zugang_entmaske($neu, $alt)
{
    $neu = (string) $neu;
    $alt = (string) $alt;
    if (strpos($neu, CAM_MASKE) === false) {
        return $neu;
    }
    if ($neu === cam_zugang_maske($alt)) {
        return $alt;
    }
    if (preg_match('/PWD=([^&]+)/i', $alt, $m)) {
        $pw = $m[1];
        $neu = preg_replace_callback('/(PWD=)' . preg_quote(CAM_MASKE, '/') . '(?=&|$)/i',
            function ($t) use ($pw) { return $t[1] . $pw; }, $neu);
    }
    if (preg_match('#^[a-z][a-z0-9+.\-]*://[^:/@]*:([^@/]+)@#i', $alt, $m)) {
        $pw = $m[1];
        $neu = preg_replace_callback('#^([a-z][a-z0-9+.\-]*://[^:/@]*):' . preg_quote(CAM_MASKE, '#') . '@#i',
            function ($t) use ($pw) { return $t[1] . ':' . $pw . '@'; }, $neu);
    }
    return (string) $neu;
}

/** URL fuer die Anzeige: Passwort durch Sterne ersetzen, Laenge bleibt sichtbar. */
function cam_maske($url)
{
    return preg_replace_callback('/PWD=([^&]*)/i', function ($m) {
        $n = strlen($m[1]);
        return 'PWD=' . str_repeat('*', min(12, $n)) . '(' . $n . ' Zeichen)';
    }, (string) $url);
}

/** Basis-URL der CGI-Schnittstelle. Bei $mit_login=false ohne USER/PWD. */
function cam_url($befehl, $mit_login = true, $id = 1)
{
    $cfg = cam_kcfg($id);
    $host = trim((string) $cfg['host']);
    if ($host === '') {
        return '';
    }
    if (strpos($host, 'http') !== 0) {
        $host = 'http://' . $host;
    }
    $url = rtrim($host, '/') . '/cgi-bin/encoder?';
    if ($mit_login) {
        $url .= 'USER=' . cam_q($cfg['user']) . '&PWD=' . cam_q($cfg['pass']) . '&';
    }
    return $url . $befehl;
}

/**
 * Adresse des fortlaufenden MJPEG-Stroms der Kamera.
 * Die ACTi-Firmware liefert unter /cgi-bin/cmd/system?GET_STREAM keinen Text,
 * sondern unmittelbar einen multipart-Bilderstrom - die beste Quelle fuer den
 * Weiterleiter, weil weder ffmpeg noch wiederholte Einzelabrufe noetig sind.
 */
function cam_mjpeg_url($id = 1)
{
    $cfg = cam_kcfg($id);
    $eigen = trim((string) $cfg['mjpeg_url']);
    if ($eigen !== '') {
        return $eigen;
    }
    $host = trim((string) $cfg['host']);
    if ($host === '') {
        return '';
    }
    if (strpos($host, 'http') !== 0) {
        $host = 'http://' . $host;
    }
    return rtrim($host, '/') . '/cgi-bin/cmd/system?USER=' . cam_q($cfg['user'])
         . '&PWD=' . cam_q($cfg['pass']) . '&GET_STREAM';
}

/**
 * Ruft die System-Schnittstelle der Kamera auf: /cgi-bin/cmd/system?<Befehl>
 * Das ist ein anderer Zweig als /cgi-bin/encoder und liefert Auskuenfte wie
 * GET_STREAM (RTSP-Adresse), GET_MODEL oder GET_FIRMWARE_VERSION.
 * Rueckgabe: array($antwort, $httpcode, $fehler)
 */
function cam_system($befehl, $id = 1)
{
    $cfg = cam_kcfg($id);
    $host = trim((string) $cfg['host']);
    if ($host === '') {
        return array(false, 0, 'Keine Kamera-Adresse konfiguriert');
    }
    if (strpos($host, 'http') !== 0) {
        $host = 'http://' . $host;
    }
    $url = rtrim($host, '/') . '/cgi-bin/cmd/system?USER=' . cam_q($cfg['user'])
         . '&PWD=' . cam_q($cfg['pass']) . '&' . $befehl;
    list($body, $code, $err) = cam_http($url, cam_zeitgrenze($id), '', $id);
    if ($body === false || $code >= 400) {
        // Zweiter Versuch ohne Zugangsdaten in der URL, dafuer mit HTTP-Anmeldung
        $url2 = rtrim($host, '/') . '/cgi-bin/cmd/system?' . $befehl;
        foreach (array('basic', 'digest') as $verf) {
            list($body2, $code2, $err2) = cam_http($url2, cam_zeitgrenze($id), $verf, $id);
            if ($body2 !== false && $code2 < 400) {
                return array($body2, $code2, '');
            }
        }
    }
    return array($body, $code, $err);
}

/**
 * Ermittelt die RTSP-Adresse: hinterlegt, sonst gebildet aus Kamera-Adresse,
 * RTSP-Port und Strom (rtsp_stream). Die Zugangsdaten werden erst hier
 * eingesetzt, damit sie nirgends gespeichert sind.
 *
 * Seit 1.9.33 OHNE GET_STREAM (Geraetemessung 26.10.2026, "E72 Kamera Gang"):
 * bis 1.9.32 fragte diese Funktion bei leerer Adresse zuerst
 * /cgi-bin/cmd/system?GET_STREAM. Die ACTi-Kamera antwortet darauf aber nicht
 * mit einer Adresse, sondern mit dem MJPEG-Strom selbst (siehe
 * cam_mjpeg_url(): gemessen HTTP 200, 10,7 MB in der cURL-Frist von 8 s,
 * Antwort false; mit den zwei Rueckfall-Anmeldungen von cam_system() 24 s).
 * Erst danach griff die gebildete Adresse - das Livebild startete rund 24 s
 * spaet, und die RTSP-Pruefung (Frist ab dem Aufruf) lief in ihre Frist.
 * Die gebildete Adresse ist am Geraet geprueft und war schon bisher der
 * Weg, der tatsaechlich griff.
 */
function cam_rtsp_url($nur_gespeichert = false, $id = 1)
{
    $cfg = cam_kcfg($id);
    $url = trim((string) $cfg['rtsp_url']);

    if ($url === '' && !$nur_gespeichert) {
        // Am Geraet geprueft: rtsp://<host>:7070//stream1 bzw. //stream2.
        // Der doppelte Schraegstrich gehoert dazu, die Kamera erwartet ihn so.
        $host = preg_replace('#^https?://#i', '', trim((string) $cfg['host']));
        $host = rtrim(explode('/', $host)[0], '/');
        $host = explode(':', $host)[0];
        $port = max(1, min(65535, (int) $cfg['rtsp_port']));
        $nr = ((int) $cfg['rtsp_stream']) === 1 ? 1 : 2;
        if ($host !== '') {
            $url = 'rtsp://' . $host . ':' . $port . '//stream' . $nr;
        }
    }
    if ($url === '') {
        return '';
    }
    /* Benutzer und Passwort in die RTSP-Adresse einsetzen, falls noch nicht
     * enthalten.
     *
     * ffmpeg kennt fuer RTSP keine getrennte Anmeldeoption - die Zugangsdaten
     * muessen in der Adresse stehen. Die Adresse geht deshalb NIE auf eine
     * Kommandozeile (/proc/<pid>/cmdline ist fuer jeden lokalen Benutzer
     * lesbar), sondern ueber eine ffconcat-Datei (0600) an ffmpeg, gestartet
     * ohne Schale: so in cam_rtsp_pruefen() und seit 1.9.32 auch im Livebild
     * (cam_stream.php, Weg 2; A6/E4). Bis 1.9.31 stand hier, ein Umweg helfe
     * nicht - die ffconcat-Datei ist der Umweg, der hilft. */
    if (strpos($url, '@') === false && trim((string) $cfg['user']) !== '') {
        $url = preg_replace('#^rtsp://#i',
            'rtsp://' . rawurlencode($cfg['user']) . ':' . rawurlencode($cfg['pass']) . '@', $url);
    }
    return $url;
}

/** RTSP-Adresse fuer die Anzeige: Passwort unkenntlich machen. */
function cam_rtsp_maske($url)
{
    return preg_replace('#(rtsp://[^:/@]*):[^@]*@#i', '$1:********@', (string) $url);
}

/** Ist ffmpeg vorhanden? Nur dann ist der RTSP-Weg moeglich. */
function cam_ffmpeg()
{
    $pfad = trim((string) @shell_exec('command -v ffmpeg 2>/dev/null'));
    return $pfad !== '' ? $pfad : '';
}

/** Frist der RTSP-Pruefung (ACTiKamera-b1), Sekunden. */
define('CAM_RTSP_FRIST_S', 8);

/** Eine Messung gilt im Reiter Test so lange als aktuell (Sekunden). */
define('CAM_RTSP_AKTUELL_S', 900);

/** Wo das letzte Ergebnis der RTSP-Pruefung liegt (Datenordner, ohne Kennwort). */
function cam_rtsp_pruefdatei()
{
    return cam_paths()['datadir'] . '/rtsp_pruefung.json';
}

/** Eine Adresse oder ffmpeg-Zeile fuer die Anzeige: ohne jedes Kennwort. */
function cam_rtsp_zeigbar($s)
{
    return cam_geheim_tilgen(cam_zugang_maske(cam_rtsp_maske((string) $s)));
}

/**
 * Ist der RTSP-Weg dieser Kamera erreichbar? (ACTiKamera-b1)
 *
 * ffmpeg EINMAL gegen die Adresse aus cam_rtsp_url() - dieselbe, die der
 * Bildstrom nimmt -, -t 1, Ausgabe nach -f null (gespeichert wird nichts),
 * Frist CAM_RTSP_FRIST_S. Das KENNWORT STEHT NIE AUF DER KOMMANDOZEILE: ffmpeg
 * kennt fuer RTSP keine getrennte Anmeldung (siehe cam_rtsp_url()), die
 * Adresse geht deshalb ueber eine ffconcat-Datei (0600, danach geloescht) an
 * ffmpeg; rtsp_transport und timeout reisen als "option"-Zeilen darin mit.
 * Gestartet wird ohne Schale (proc_open mit Feld), die Prozessliste zeigt
 * nur den Pfad der Datei.
 *
 * Rueckgabe array(kamera, zeit, stand 1|0|-1, grund, dauer_ms, adresse) -
 * adresse und grund ohne Kennwort. stand -1 = nicht pruefbar (kein ffmpeg,
 * keine Adresse).
 */
function cam_rtsp_pruefen($id = 1)
{
    $t0 = cam_uhr();
    $aus = array('kamera' => (int) $id, 'zeit' => date('c'), 'stand' => -1,
                 'grund' => '', 'dauer_ms' => 0, 'adresse' => '');
    $ff = cam_ffmpeg();
    if ($ff === '') {
        $aus['grund'] = cam_t('TEST.G_RTSP_FFMPEG');
        return $aus;
    }
    $url = cam_rtsp_url(false, $id);
    if ($url === '') {
        $aus['grund'] = cam_t('TEST.G_RTSP_ADRESSE');
        return $aus;
    }
    $aus['adresse'] = cam_rtsp_zeigbar($url);
    $p = cam_paths();
    $datei = $p['datadir'] . '/rtsp_pruefung.' . getmypid() . '.' . mt_rand(100000, 999999) . '.ffconcat';
    /* ffconcat: in einfachen Anfuehrungszeichen gilt nichts als Sonderzeichen;
       ein Anfuehrungszeichen selbst wird als '\'' geschrieben. */
    $inhalt = "ffconcat version 1.0\n"
        . "file '" . str_replace("'", "'\\''", $url) . "'\n"
        . "option rtsp_transport tcp\n"
        . "option timeout 5000000\n";
    if (!cam_datei_schreiben($datei, $inhalt, 0600)) {
        $aus['stand'] = 0;
        $aus['grund'] = cam_t('TEST.G_RTSP_DATEI');
        return $aus;
    }
    $befehl = array($ff, '-nostdin', '-hide_banner', '-loglevel', 'error',
        '-f', 'concat', '-safe', '0', '-protocol_whitelist', 'file,rtsp,rtp,tcp,udp',
        '-i', $datei, '-t', '1', '-an', '-f', 'null', '-progress', 'pipe:1', '-nostats', '-');
    $rohre = array();
    $pr = @proc_open($befehl, array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'),
                                    2 => array('pipe', 'w')), $rohre);
    if (!is_resource($pr)) {
        @unlink($datei);
        $aus['stand'] = 0;
        $aus['grund'] = cam_t('TEST.G_RTSP_START');
        return $aus;
    }
    fclose($rohre[0]);
    stream_set_blocking($rohre[1], false);
    stream_set_blocking($rohre[2], false);
    $fehler = '';
    $ausg = '';
    $rc = null;
    $zeit_um = false;
    $ende = $t0 + CAM_RTSP_FRIST_S;
    while (true) {
        $st = proc_get_status($pr);
        $fehler .= (string) stream_get_contents($rohre[2]);
        $ausg .= (string) stream_get_contents($rohre[1]);
        if (strlen($fehler) > 16384) { $fehler = substr($fehler, -8192); }
        if (strlen($ausg) > 16384) { $ausg = substr($ausg, -8192); }
        if (!$st['running']) {
            $rc = (int) $st['exitcode'];
            break;
        }
        if (cam_uhr() >= $ende) {
            $zeit_um = true;
            proc_terminate($pr, 15);
            usleep(300000);
            $st2 = proc_get_status($pr);
            if ($st2['running']) { proc_terminate($pr, 9); }
            break;
        }
        $r = array($rohre[1], $rohre[2]);
        $w = null;
        $e = null;
        @stream_select($r, $w, $e, 0, 200000);
    }
    $fehler .= (string) stream_get_contents($rohre[2]);
    $ausg .= (string) stream_get_contents($rohre[1]);
    fclose($rohre[1]);
    fclose($rohre[2]);
    $rc_zu = proc_close($pr);
    if ($rc === null) { $rc = $rc_zu; }
    @unlink($datei);
    $aus['dauer_ms'] = (int) round((cam_uhr() - $t0) * 1000);
    if ($zeit_um) {
        $aus['stand'] = 0;
        $ac_m = cam_rtsp_meldung($fehler, $datei);
        $aus['grund'] = ($ac_m !== ''
            ? sprintf(cam_t('TEST.G_RTSP_FRIST_MELDUNG'), CAM_RTSP_FRIST_S, $ac_m)
            : sprintf(cam_t('TEST.G_RTSP_FRIST'), CAM_RTSP_FRIST_S)) . cam_rtsp_deutung($fehler);
        return $aus;
    }
    if ((int) $rc === 0) {
        /* Erreichbar heisst: es kam mindestens ein Bild (-progress meldet
           frame=N). Ein Ende ohne Bild ist kein Haken. */
        $bilder = preg_match_all('/^frame=([0-9]+)/m', $ausg, $fm) ? (int) $fm[1][count($fm[1]) - 1] : 0;
        if ($bilder > 0) {
            $aus['stand'] = 1;
        } else {
            $aus['stand'] = 0;
            $aus['grund'] = cam_t('TEST.G_RTSP_KEINBILD') . cam_rtsp_deutung($fehler);
        }
        return $aus;
    }
    $ac_m = cam_rtsp_meldung($fehler, $datei);
    $aus['stand'] = 0;
    $aus['grund'] = ($ac_m !== '' ? $ac_m : sprintf(cam_t('TEST.G_RTSP_RC'), (int) $rc))
        . cam_rtsp_deutung($fehler);
    return $aus;
}

/**
 * Die aussagekraeftigste ffmpeg-Zeile fuer den Grund - maskiert, ohne den Pfad
 * der Uebergabedatei (Nachtrag nach der Geraetemessung vom 30.09.2026).
 * Uebergangen werden Zeilen, die nur "Error opening input file <pfad>" bzw.
 * "Error opening input files: ..." sagen (ffmpeg 7 wiederholt damit die Zeile
 * davor) und jede Zeile mit dem Pfad der ffconcat-Datei. Gewaehlt wird die
 * letzte uebrige Zeile; '' = keine. Die Kennung "[mjpeg @ 0x55...]" wird zu
 * "[mjpeg]" gekuerzt.
 */
function cam_rtsp_meldung($fehler, $datei)
{
    $zeilen = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $fehler)), 'strlen'));
    for ($i = count($zeilen) - 1; $i >= 0; $i--) {
        $z = $zeilen[$i];
        if (($datei !== '' && strpos($z, (string) $datei) !== false) || strpos($z, '.ffconcat') !== false
            || preg_match('/^Error opening (input|output) files?\b/i', $z)) {
            continue;
        }
        $z = preg_replace('/^\[([^\]@]+?) @ 0x[0-9a-fA-F]+\]\s*/', '[$1] ', $z);
        return substr(cam_rtsp_zeigbar($z), 0, 240);
    }
    return '';
}

/**
 * Zusatz, wenn ffmpeg die Kamera erreicht, ihren Strom aber nicht lesen kann
 * ("Picture size 0x0", "Invalid data found") - am Geraet am 30.09.2026 mit
 * einer ACTi-Kamera gemessen, die per RTSP MJPEG liefert.
 *
 * Seit 1.9.33 (Geraetetest 26.10.2026, "E72 Kamera Gang"): "Picture size
 * 0x0" und "unspecified size" heissen MJPEG ueber 2040 Pixel - RTP/JPEG
 * (RFC 2435) traegt Breite und Hoehe nur bis 2040; Stream 1 dieser Kameras
 * ist MJPEG 2048x1536. Dafuer eine eigene Meldung mit der Empfehlung
 * stream2 (TEST.G_RTSP_MJPEG2040); "Invalid data found" behaelt die
 * allgemeine. cam_rtsp_pruefen() haengt den Zusatz seither auch an "ffmpeg
 * endete ohne ein einziges Bild".
 */
function cam_rtsp_deutung($fehler)
{
    if (preg_match('/Picture size 0x0|unspecified size/i', (string) $fehler)) {
        return ' – ' . cam_t('TEST.G_RTSP_MJPEG2040');
    }
    return preg_match('/Invalid data found/i', (string) $fehler)
        ? ' – ' . cam_t('TEST.G_RTSP_KODIERUNG') : '';
}

/** Die Ergebnisse einer Pruefung ablegen (je Kamera, ohne Kennwort). */
function cam_rtsp_pruefung_merken(array $erg)
{
    $js = json_encode(array_values($erg), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $js !== false && cam_datei_schreiben(cam_rtsp_pruefdatei(), $js, 0600);
}

/** Das letzte Ergebnis: array(kamera => Ergebnis) oder leer. */
function cam_rtsp_pruefung_lesen()
{
    $aus = array();
    foreach (cam_json_lesen(cam_rtsp_pruefdatei()) as $r) {
        if (is_array($r) && isset($r['kamera'], $r['zeit'], $r['stand'])) {
            $aus[(int) $r['kamera']] = $r + array('grund' => '', 'dauer_ms' => 0, 'adresse' => '');
        }
    }
    return $aus;
}

/**
 * Eine Adresse ueber die PHP-Streams abrufen (C5, Pruefung 29.09.2026).
 * Rueckgabe: array(Inhalt oder false, HTTP-Code oder 0, WWW-Authenticate).
 *
 * Ueber fopen() und stream_get_meta_data() statt ueber die alte
 * Kopfzeilen-Variable von PHP: 8.5 meldet sie schon beim Uebersetzen als
 * ueberholt - bei jedem Einbinden dieser Bibliothek, auch mit cURL. Mit
 * display_errors an ging die Meldung vor jeder Antwort hinaus, und
 * cam.php?foto=1 ohne Token antwortete 200 statt 403 (gemessen unter 8.5.11).
 * Die Ersatzfunktion gibt es unter 7.4 nicht; wrapper_data gibt es in allen
 * Fassungen. Bauform eb_http_abruf() (Einspeisebremse 0.9.28).
 */
function cam_http_abruf($url, $ctx)
{
    $fp = @fopen($url, 'r', false, $ctx);
    if ($fp === false) {
        return array(false, 0, '');
    }
    $meta = @stream_get_meta_data($fp);
    $body = @stream_get_contents($fp);
    @fclose($fp);
    $code = 0;
    $wwwauth = '';
    $kopf = (is_array($meta) && isset($meta['wrapper_data']) && is_array($meta['wrapper_data']))
        ? $meta['wrapper_data'] : array();
    foreach ($kopf as $h) {
        if (!is_string($h)) { continue; }
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) { $code = (int) $m[1]; }
        if (stripos($h, 'WWW-Authenticate:') === 0) { $wwwauth = trim(substr($h, 17)); }
    }
    return array($body, $code, $wwwauth);
}

/**
 * Rohabruf mit cURL, faellt auf PHP-Streams zurueck.
 * $auth: '' = keine HTTP-Anmeldung (Zugangsdaten stehen in der URL),
 *        'basic' oder 'digest' = zusaetzliche HTTP-Anmeldung.
 */
function cam_http($url, $timeout = 8, $auth = '', $id = 1)
{
    if ($url === '') {
        return array(false, 0, 'Keine Kamera-Adresse konfiguriert');
    }
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(5, $timeout));
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        if ($auth === 'basic' || $auth === 'digest') {
            $cfg = cam_kcfg($id);
            curl_setopt($ch, CURLOPT_HTTPAUTH, $auth === 'digest' ? CURLAUTH_DIGEST : CURLAUTH_BASIC);
            curl_setopt($ch, CURLOPT_USERPWD, $cfg['user'] . ':' . $cfg['pass']);
        }
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = ($body === false) ? ('cURL-Fehler: ' . curl_error($ch)) : '';
        if (PHP_VERSION_ID < 80000) { curl_close($ch); }
        return array($body, $code, $err);
    }
    /* ---------------- Rueckfall ohne cURL ----------------
     *
     * Hier lag ein stiller Fehler: nur 'basic' bekam eine Kopfzeile. Verlangte
     * die Kamera 'digest', ging die Anfrage OHNE jede Anmeldung hinaus, die
     * Kamera antwortete mit 401, und im Protokoll stand nur "Verbindung
     * fehlgeschlagen" - man haette ewig an den Zugangsdaten gesucht, die in
     * Ordnung waren. Deshalb wird Digest hier vollstaendig nachgebaut.
     */
    $cfg = cam_kcfg($id);
    /* Keine Weiterleitungen: curl folgt ohne CURLOPT_FOLLOWLOCATION keiner,
       file_get_contents dagegen von sich aus bis zu zwanzigmal - und schickt
       den mitgegebenen Kopf ERNEUT, samt Authorization. Wohin weitergeleitet
       wird, bestimmt die Gegenstelle. Damit haenge es davon ab, ob php-curl
       geladen ist, ob Zugangsdaten abfliessen koennen. */
    $grund = array('timeout' => $timeout, 'ignore_errors' => true,
                   'follow_location' => 0, 'max_redirects' => 1,
                   'user_agent' => 'LoxBerry ACTi-Plugin');

    $anfrage = function ($kopf) use ($url, $grund) {
        $opt = $grund;
        if ($kopf !== '') { $opt['header'] = $kopf; }
        $ctx = stream_context_create(array('http' => $opt));
        return cam_http_abruf($url, $ctx);
    };

    if ($auth === 'basic') {
        list($body, $code, ) = $anfrage('Authorization: Basic '
            . base64_encode($cfg['user'] . ':' . $cfg['pass']));
        return array($body, $code, $body === false ? 'Verbindung fehlgeschlagen' : '');
    }

    if ($auth === 'digest') {
        // Erster Anlauf ohne Anmeldung - die Kamera liefert die Vorgabewerte
        // (realm, nonce, qop) in ihrer 401-Antwort mit.
        list($body, $code, $wwwauth) = $anfrage('');
        if ($code !== 401 || stripos($wwwauth, 'Digest') !== 0) {
            // Kein Digest verlangt (oder gleich durchgelassen) - so lassen.
            return array($body, $code, $body === false ? 'Verbindung fehlgeschlagen' : '');
        }
        $kopf = cam_digest_header($wwwauth, $url, $cfg['user'], $cfg['pass'], 'GET');
        if ($kopf === '') {
            return array(false, 401, 'Die Kamera verlangt Digest, die Vorgabe liess sich '
                                   . 'aber nicht auswerten: ' . $wwwauth);
        }
        list($body, $code, ) = $anfrage($kopf);
        return array($body, $code, $body === false ? 'Verbindung fehlgeschlagen' : '');
    }

    list($body, $code, ) = $anfrage('');
    return array($body, $code, $body === false ? 'Verbindung fehlgeschlagen' : '');
}

/**
 * Baut die Authorization-Kopfzeile fuer HTTP Digest (RFC 2617).
 *
 * NACHGEBAUTES PROTOKOLL, ALSO GEGEN DAS ORIGINAL GEMESSEN: Die Funktion
 * liefert fuer das Rechenbeispiel aus RFC 2617, Abschnitt 3.5, genau den dort
 * abgedruckten Wert
 *   6629fae49393a05397450978507c4ef1
 * Wer hier etwas aendert, prueft das mit cam_digest_selbsttest() nach.
 *
 * Unterstuetzt qop=auth und den alten Fall ganz ohne qop. qop=auth-int bleibt
 * aussen vor - dafuer muesste der Rumpf vorab bekannt sein, und keine Kamera
 * verlangt es.
 */
function cam_digest_header($wwwauth, $url, $user, $pass, $methode = 'GET',
                           $cnonce = null, $nc = '00000001')
{
    $w = array();
    // Die Werte stehen als  name="wert"  oder unquoted  name=wert  darin.
    if (preg_match_all('/(\w+)\s*=\s*(?:"([^"]*)"|([^,\s]+))/', $wwwauth, $m, PREG_SET_ORDER)) {
        /* Gruppe 3 (unquoted) ist bei einem gequoteten Treffer die letzte und
           unbeteiligte - PREG_SET_ORDER laesst sie dann ganz weg. Ein leerer
           gequoteter Wert (opaque="") endete bis 1.9.20 in "Undefined
           offset/array key 3" und NULL, und opaque fehlte in der Antwort
           (Pruefung-ACTiKamera-1.9.21/messe_camlib.php, Faelle D1 und D4). */
        foreach ($m as $t) { $w[strtolower($t[1])] = isset($t[3]) ? $t[3] : $t[2]; }
    }
    if (!isset($w['realm']) || !isset($w['nonce'])) { return ''; }

    $pfad = parse_url($url, PHP_URL_PATH);
    if ($pfad === null || $pfad === false || $pfad === '') { $pfad = '/'; }
    $frage = parse_url($url, PHP_URL_QUERY);
    if ($frage !== null && $frage !== false && $frage !== '') { $pfad .= '?' . $frage; }

    $ha1 = md5($user . ':' . $w['realm'] . ':' . $pass);
    $ha2 = md5($methode . ':' . $pfad);

    // qop kann mehrere Verfahren nennen ("auth,auth-int") - auth waehlen.
    $qop = '';
    if (isset($w['qop'])) {
        foreach (explode(',', $w['qop']) as $q) {
            if (strtolower(trim($q)) === 'auth') { $qop = 'auth'; break; }
        }
    }

    $teile = array(
        'username="' . $user . '"',
        'realm="' . $w['realm'] . '"',
        'nonce="' . $w['nonce'] . '"',
        'uri="' . $pfad . '"',
    );
    if ($qop === 'auth') {
        if ($cnonce === null) { $cnonce = substr(md5(uniqid('', true)), 0, 8); }
        $antwort = md5($ha1 . ':' . $w['nonce'] . ':' . $nc . ':' . $cnonce . ':auth:' . $ha2);
        $teile[] = 'qop=auth';
        $teile[] = 'nc=' . $nc;
        $teile[] = 'cnonce="' . $cnonce . '"';
    } else {
        $antwort = md5($ha1 . ':' . $w['nonce'] . ':' . $ha2);
    }
    $teile[] = 'response="' . $antwort . '"';
    if (isset($w['opaque'])) { $teile[] = 'opaque="' . $w['opaque'] . '"'; }
    if (isset($w['algorithm'])) { $teile[] = 'algorithm=' . $w['algorithm']; }

    return 'Authorization: Digest ' . implode(', ', $teile);
}

/**
 * Selbsttest gegen das Rechenbeispiel aus RFC 2617, Abschnitt 3.5.
 * Rueckgabe: array(bestanden, erhaltener Wert, erwarteter Wert)
 */
function cam_digest_selbsttest()
{
    $wwwauth = 'Digest realm="testrealm@host.com", qop="auth,auth-int", '
             . 'nonce="dcd98b7102dd2f0e8b11d0f600bfb0c093", '
             . 'opaque="5ccc069c403ebaf9f0171e9517f40e41"';
    $kopf = cam_digest_header($wwwauth, 'http://www.nowhere.org/dir/index.html',
                              'Mufasa', 'Circle Of Life', 'GET', '0a4f113b', '00000001');
    $soll = '6629fae49393a05397450978507c4ef1';
    $ist = preg_match('/response="([0-9a-f]{32})"/', $kopf, $m) ? $m[1] : '';
    return array($ist === $soll, $ist, $soll);
}

/**
 * Ein Bild von der Kamera holen. Probiert - solange das Anmeldeverfahren auf
 * "auto" steht - mehrere Kombinationen durch und merkt sich die erfolgreiche.
 * Rueckgabe: array(JPEG|false, Beschreibung des Wegs, Fehlertext)
 */
function cam_abruf_fehler($body, $code, $err)
{
    $t = $err !== '' ? (string) $err : ($body === false || $body === '' ? 'keine Antwort (HTTP ' . $code . ')' : strip_tags(substr((string) $body, 0, 4000)));
    $t = trim(substr(trim((string) preg_replace('/[\x00-\x20\x7f]+/', ' ', cam_geheim_tilgen(cam_maske($t)))), 0, 120));
    return preg_match('//u', $t) === 1 ? $t : (string) preg_replace('/[\x80-\xff]+/', '?', $t);
}

/** Der zuletzt erfolgreiche Abrufweg. Er gilt nur, solange die Angaben zur Kamera dieselben sind. */
function cam_weg_datei($id) { return cam_paths()['tmp'] . '/weg' . cam_sx($id) . '.txt'; }

function cam_weg_kennung($id)
{
    $c = cam_kcfg($id);
    $t = array();
    foreach (array('host', 'channel', 'auth', 'resolution', 'snapcmd', 'user') as $f) { $t[] = isset($c[$f]) ? (string) $c[$f] : ''; }
    return substr(sha1(implode("\n", $t)), 0, 12);
}

function cam_weg_lesen($id)
{
    $f = cam_weg_datei($id);
    $t = is_file($f) ? explode('|', trim((string) @file_get_contents($f)), 3) : array();
    return count($t) === 3 && $t[0] === cam_weg_kennung($id) ? array($t[2], $t[1]) : null;
}

function cam_weg_merken($id, $befehl, $verf)
{
    $f = cam_weg_datei($id);
    if (!is_dir(dirname($f))) { @mkdir(dirname($f), 0775, true); }
    @file_put_contents($f, cam_weg_kennung($id) . '|' . $verf . '|' . $befehl, LOCK_EX);
}

function cam_fetch_jpeg($id = 1)
{
    $cfg = cam_kcfg($id);
    $p = cam_paths();
    $res = trim((string) $cfg['resolution']);
    $kanal = max(1, (int) $cfg['channel']);
    $befehle = array();
    if (trim((string) $cfg['snapcmd']) !== '') {
        $befehle[] = trim((string) $cfg['snapcmd']);
    }
    if ($res !== '') {
        $befehle[] = 'SNAPSHOT=' . $res . '&DUMMY=n';
        $befehle[] = 'SNAPSHOT=' . $res;
    }
    $befehle[] = 'SNAPSHOT=N1920x1080,100&DUMMY=n';
    $befehle[] = 'SNAPSHOT=N1280x720,100&DUMMY=n';
    $befehle[] = 'SNAPSHOT&DUMMY=n';
    $befehle[] = 'SNAPSHOT';
    $befehle[] = 'CHANNEL=' . $kanal . '&SNAPSHOT&DUMMY=n';
    $befehle = array_values(array_unique($befehle));
    $verfahren = $cfg['auth'] === 'auto' ? array('url', 'basic', 'digest') : array($cfg['auth']);

    // Zuletzt erfolgreicher Weg zuerst
    $wege = array_filter(array(cam_weg_lesen($id)));
    foreach ($verfahren as $v) {
        foreach ($befehle as $b) {
            $wege[] = array($b, $v);
        }
    }
    // Eine vollstaendig hinterlegte URL hat immer Vorrang - damit laesst sich
    // eine nachweislich funktionierende Adresse unveraendert uebernehmen.
    $fertig = trim((string) $cfg['snapurl']);
    if ($fertig !== '') {
        $u = $fertig . (strpos($fertig, '?') === false ? '?' : '&') . 'z=' . time();
        list($body, $code, $err) = cam_http($u, (int) $cfg['timeout'], '', $id);
        if ($body !== false && substr((string) $body, 0, 2) === "\xff\xd8") {
            return array($body, 'vollstaendige URL', '');
        }
        $letzterFehler = cam_abruf_fehler($body, $code, $err);
        if ($code === 401 || stripos((string) $letzterFehler, 'not authorized') !== false) {
            return array(false, '', 'Die hinterlegte vollstaendige URL wird abgewiesen (HTTP ' . $code . '): ' . $letzterFehler);
        }
    }

    $letzterFehler = isset($letzterFehler) ? $letzterFehler : '';

    /* Gesamtschranke ueber ALLE Versuche.
     *
     * Ohne sie probiert die Suche mit den ausgelieferten Vorgaben 5 Befehle
     * mal 3 Anmeldeverfahren = 15 Versuche zu je 8 Sekunden durch. Gemessen
     * gegen eine nicht antwortende Adresse: 120 Sekunden, in denen ein
     * ?foto=1 beim Klingeln einen PHP-Arbeitsprozess festhaelt - und davon hat
     * ein LoxBerry nur eine Handvoll.
     *
     * Die volle Suche gehoert in die Diagnose, nicht in den Klingelweg. Wer
     * sie braucht, drueckt im Reiter Test auf "Diagnose".
     */
    $ac_frist = cam_uhr() + max(5, min(120, 3 * (int) $cfg['timeout']));
    foreach ($wege as $w) {
        if (cam_uhr() > $ac_frist) {
            $letzterFehler = $letzterFehler !== ''
                ? $letzterFehler . ' (Suche nach ' . (int) (3 * (int) $cfg['timeout'])
                  . ' s abgebrochen)'
                : 'Die Kamera hat innerhalb der Zeitschranke nicht geantwortet.';
            break;
        }
        list($befehl, $verf) = $w;
        // Bei HTTP-Anmeldung die Zugangsdaten NICHT zusaetzlich in die URL schreiben
        $url = cam_url($befehl, $verf === 'url', $id);
        list($body, $code, $err) = cam_http($url, (int) $cfg['timeout'], $verf === 'url' ? '' : $verf, $id);
        if ($body !== false && $body !== '' && substr((string) $body, 0, 2) === "\xff\xd8") {
            cam_weg_merken($id, $befehl, $verf);
            return array($body, $befehl . ' / ' . $verf, '');
        }
        $letzterFehler = cam_abruf_fehler($body, $code, $err);
    }
    /* Den gelernten Weg NICHT bei jedem Fehlschlag wegwerfen.
       Eine Kamera, die kurz nicht antwortet, hat ihren Befehl nicht geaendert;
       bis 1.9.7 kostete jeder Aussetzer den Merker, und der naechste Abruf
       suchte wieder von vorn. Erst nach mehreren Fehlschlaegen in Folge ist
       die Annahme "der Weg stimmt noch" fragwuerdig. */
    $ac_b = cam_betrieb($id);
    if ((int) $ac_b['fehler'] >= 3) {
        @unlink(cam_weg_datei($id));
    }
    return array(false, '', $letzterFehler);
}

/**
 * Diagnose: probiert alle Kombinationen aus Befehl und Anmeldeverfahren und
 * meldet fuer jede, was die Kamera geantwortet hat. Das ist der schnellste Weg,
 * die Eigenheiten eines bestimmten ACTi-Modells zu finden.
 */
function cam_diag($id = 1)
{
    $cfg = cam_kcfg($id);
    $kanal = max(1, (int) $cfg['channel']);
    $res = trim((string) $cfg['resolution']);
    $befehle = array();
    if (trim((string) $cfg['snapcmd']) !== '') {
        $befehle[] = trim((string) $cfg['snapcmd']);
    }
    if ($res !== '') {
        $befehle[] = 'SNAPSHOT=' . $res . '&DUMMY=n';
    }
    /* GET_STREAM stand hier bis 1.9.7 mit in der Liste - der Befehl gehoert
       aber an /cgi-bin/cmd/system und nicht an /cgi-bin/encoder. Drei der
       Diagnosezeilen konnten deshalb nie gelingen und haben nur Zeit gekostet
       (drei Anmeldeverfahren mal ein aussichtsloser Befehl). Die
       System-Schnittstelle beantwortet der Knopf "Kamera-Auskunft". */
    foreach (array('SNAPSHOT=N1920x1080,100&DUMMY=n', 'SNAPSHOT=N1280x720,100&DUMMY=n',
                   'SNAPSHOT=N640x480,100&DUMMY=n', 'SNAPSHOT&DUMMY=n', 'SNAPSHOT',
                   'CHANNEL=' . $kanal . '&SNAPSHOT&DUMMY=n') as $b) {
        $befehle[] = $b;
    }
    $befehle = array_values(array_unique($befehle));
    $zeilen = array();
    $fertig = trim((string) $cfg['snapurl']);
    if ($fertig !== '') {
        list($body, $code, $err) = cam_http($fertig, cam_zeitgrenze($id), '', $id);
        $jpeg = ($body !== false && substr((string) $body, 0, 2) === "\xff\xd8");
        $zeilen[] = array('befehl' => 'VOLLSTAENDIGE URL', 'auth' => 'wie hinterlegt', 'http' => $code,
            'ms' => 0, 'ok' => $jpeg ? 1 : 0,
            'antwort' => $jpeg ? ('JPEG, ' . round(strlen($body) / 1024) . ' kB') : cam_abruf_fehler($body, $code, $err));
        if ($jpeg) {
            return $zeilen;
        }
    }
    foreach (array('url', 'basic', 'digest') as $verf) {
        foreach ($befehle as $befehl) {
            $url = cam_url($befehl, $verf === 'url', $id);
            $start = cam_uhr();
            list($body, $code, $err) = cam_http($url, cam_zeitgrenze($id), $verf === 'url' ? '' : $verf, $id);
            $ms = round((cam_uhr() - $start) * 1000);
            $jpeg = ($body !== false && substr((string) $body, 0, 2) === "\xff\xd8");
            $antwort = $jpeg ? ('JPEG, ' . round(strlen($body) / 1024) . ' kB') : cam_abruf_fehler($body, $code, $err);
            $zeilen[] = array(
                'befehl' => $befehl, 'auth' => $verf, 'http' => $code,
                'ms' => $ms, 'ok' => $jpeg ? 1 : 0, 'antwort' => $antwort,
            );
            if ($jpeg) {
                // Erfolgreichen Weg gleich merken
                cam_weg_merken($id, $befehl, $verf);
                cam_log('Diagnose: erfolgreicher Weg gefunden - ' . $befehl . ' / ' . $verf);
                return $zeilen;
            }
        }
    }
    cam_log('Diagnose: keine Kombination lieferte ein Bild (' . count($zeilen) . ' Versuche)');
    return $zeilen;
}

/**
 * Einen Schnappschuss holen und speichern.
 * Rueckgabe: array(ok, Dateiname|Fehlertext)
 */
function cam_snapshot($anlass = 'manuell', $id = 1)
{
    $cfg = cam_kcfg($id);
    $sx = cam_sx($id);
    list($body, $weg, $err) = cam_fetch_jpeg($id);
    if ($body === false) {
        cam_log('FEHLER Schnappschuss ' . cam_kname($id) . ' (' . $anlass . '): ' . $err);
        $hinweis = stripos($err, 'not authorized') !== false
            ? ' Tipp: Benutzer/Passwort pruefen und im Reiter Test die Anmeldearten durchprobieren.' : '';
        return array(0, 'Kein Bild erhalten: ' . $err . $hinweis);
    }
    $dir = cam_ordner_anlegen($id, 'bilder');
    // Millisekunden im Namen: Klingel und Bewegung koennen in derselben
    // Sekunde ausloesen. Bei gleichem Anlass waere der Name sonst identisch
    // und die zweite Aufnahme ueberschriebe die erste.
    // %F statt %f: %f setzt das Dezimalzeichen der Locale ein. Unter einer
    // Komma-Locale gab es keinen Punkt, und die Millisekunden fielen auf
    // '000' (Pruefung-ACTiKamera-1.9.21/messe_camlib.php, Fall M1).
    $ms = explode('.', sprintf('%.3F', microtime(true)));
    $name = date('Ymd_His') . '-' . (isset($ms[1]) ? $ms[1] : '000')
          . '_' . preg_replace('/[^a-z0-9]/i', '', $anlass) . '.jpg';
    /* Unteilbar (C6): bis 1.9.22 blieb bei voller Karte eine gekuerzte Datei
       im Archiv, wurde in BILDER gezaehlt und ueber ?bild= ausgeliefert
       (in WSL gemessen, ulimit -f 20: 20480 statt 60004 Byte). */
    if (!cam_schreibe_unteilbar($dir . '/' . $name, $body)) {
        cam_log('FEHLER: Bild konnte nicht gespeichert werden: ' . $dir . '/' . $name);
        return array(0, 'Bild konnte nicht gespeichert werden');
    }
    // Immer auch als "letztes Bild" ablegen - das holt sich Loxone.
    // Unteilbar, weil mehrere Ausloeser gleichzeitig hier ankommen koennen.
    cam_letztesbild_ablegen($id, $body);
    cam_log('Schnappschuss gespeichert, ' . cam_kname($id) . ' (' . $anlass . '): '
        . $name . ', ' . round(strlen($body) / 1024) . ' kB, Weg: ' . $weg);

    /* Die Objekterkennung VOR dem Schreiben der Zustandsdatei, und die Datei
       nur einmal schreiben.
       Bis 1.9.8 stand hier ein Schreibvorgang davor und einer danach, mit
       einem Abruf von bis zu 20 Sekunden dazwischen. Loesen zwei Ausloeser
       kurz nacheinander aus, ueberschreibt der zweite Schreibvorgang der
       FRUEHEREN Aufnahme den Stand der spaeteren - letztesbild.jpg zeigt dann
       das neuere Bild, letztesbild.json nennt die aeltere Datei, und ALTER,
       PERSON und OBJEKTE in Loxone stammen alle aus dieser Datei. */
    $objekte = cam_ai($dir . '/' . $name);
    if ($objekte) {
        cam_log('Erkannt (' . cam_kname($id) . '): ' . implode(', ', $objekte));
    }
    // EIN Zeitpunkt fuer zeit (Datei und MQTT) und zeit_unix (cam_mqtt_zustand()), seit 1.9.32.
    $ac_jetzt = time();
    cam_schreibe_unteilbar(cam_kdatei($id, 'letztesbild', 'json'), json_encode(array(
        'datei' => $name, 'anlass' => $anlass, 'zeit' => date('c', $ac_jetzt),
        'bytes' => strlen($body), 'objekte' => $objekte,
    )));
    cam_mqtt(array('letztes_bild' . $sx => $name, 'anlass' . $sx => $anlass,
                   'zeit' . $sx => date('c', $ac_jetzt), 'objekte' . $sx => implode(',', $objekte)));
    /* Sofort senden (A10, seit 1.9.32): BILDER, PUSHAKTIV, PERSON, OBJEKTE,
       zeit_unix ... nur, was sich geaendert hat - bis 1.9.31 erst mit dem
       naechsten Minutenlauf. Der Lauf danach findet keine Aenderung mehr
       (gemeinsamer Merker). Vor den Webhooks: die brauchen bis zu 2 x 13 s. */
    cam_mqtt_zustand();
    cam_webhooks($name, $anlass, $objekte, $id);
    if (cam_cleanup() > 0) { cam_mqtt_zustand(); }     // BILDER und CLIPS nach dem Aufraeumen
    return array(1, $name . ($objekte ? ' (' . implode(', ', $objekte) . ')' : ''));
}

/**
 * Kurzen Clip aufnehmen: mehrere Einzelbilder im Abstand von 1/fps Sekunden.
 * ACTi-Kameras liefern MJPEG; ein echter Videoschnitt wuerde ffmpeg
 * voraussetzen - die Bildserie kommt ohne Zusatzpakete aus und reicht,
 * um zu sehen wer vor der Tuer stand.
 */
function cam_clip($anlass = 'klingel', $id = 1)
{
    $cfg = cam_kcfg($id);
    $sx = cam_sx($id);
    $sek = max(2, min(60, (int) $cfg['clip_seconds']));
    $fps = max(1, min(5, (int) $cfg['clip_fps']));
    $oben = cam_ordner_anlegen($id, 'clips');
    for ($i = 0; $i < 10; $i++) {     // zwei Ausloeser in derselben Sekunde: der zweite bekommt die naechste freie
        $dir = $oben . '/' . date('Ymd_His', time() + $i) . '_' . preg_replace('/[^a-z0-9]/i', '', $anlass);
        if (@mkdir($dir, 0775)) { break; }
    }
    $nr = 0;          // fortlaufende Nummer im Ordner
    $n = 0;           // wirklich geschriebene Bilder
    $letztes = false; // Inhalt des letzten geschriebenen Bildes
    $letzter_pfad = '';
    $ende = cam_uhr() + $sek;
    while (cam_uhr() < $ende) {
        list($body, $weg, $err) = cam_fetch_jpeg($id);
        if ($body !== false) {
            // Gezaehlt wird, was wirklich auf der Karte steht. Bis 1.9.7 zaehlte
            // die Nummer auch dann hoch, wenn das Schreiben fehlschlug - das
            // Protokoll meldete dann Bilder, die es nicht gibt.
            $datei = sprintf('%s/%03d.jpg', $dir, ++$nr);
            if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
            // Unteilbar (C6): ein gekuerztes Bild bleibt nicht in der Serie.
            if (cam_schreibe_unteilbar($datei, $body)) {
                $n++;
                $letztes = $body;
                $letzter_pfad = $datei;
            }
        }
        usleep((int) (1000000 / $fps));
    }
    cam_log('Clip aufgenommen, ' . cam_kname($id) . ' (' . $anlass . '): '
        . $n . ' Bilder in ' . $dir);

    /* Eine Bildserie ist eine Aufnahme wie jede andere.
     *
     * Bis 1.9.7 endete diese Funktion hier: kein letztesbild.jpg, keine
     * Zustandsdatei, keine Objekterkennung, kein MQTT, kein Webhook. Damit
     * blieb PUSHAKTIV nach einer Bildserie auf 0 und ALTER wuchs weiter - wer
     * die Klingel nach der Befehlstabelle im Reiter "Einbindung in Loxone" auf
     * ?clip=1 gelegt hat, bekam nie eine Pushnachricht. Der Reiter bietet
     * ?clip=1 gleichrangig neben ?foto=1 an, und die Anleitung sagt PUSHAKTIV
     * "nach jeder Aufnahme" zu.
     *
     * Anders als cam_snapshot() wird die Zustandsdatei hier nur EINMAL
     * geschrieben, naemlich nach der Objekterkennung. Zwei Schreibvorgaenge mit
     * einem Abruf von bis zu 20 Sekunden dazwischen sind ein Zeitfenster, in
     * dem eine spaetere Aufnahme von einer frueheren ueberschrieben wird.
     *
     * Kam kein einziges Bild an, wird auch nichts vermerkt: eine Zustandsdatei
     * ohne Aufnahme dahinter waere eine Falschaussage an Loxone.
     */
    if ($n > 0 && $letztes !== false) {
        cam_letztesbild_ablegen($id, $letztes);
        $objekte = cam_ai($letzter_pfad);
        if ($objekte) {
            cam_log('Erkannt: ' . implode(', ', $objekte));
        }
        $name = basename($dir) . '/' . basename($letzter_pfad);
        $ac_jetzt = time();
        cam_schreibe_unteilbar(cam_kdatei($id, 'letztesbild', 'json'), json_encode(array(
            'datei' => $name, 'anlass' => $anlass, 'zeit' => date('c', $ac_jetzt),
            'bytes' => strlen($letztes), 'objekte' => $objekte,
        )));
        cam_mqtt(array('letztes_bild' . $sx => $name, 'anlass' . $sx => $anlass,
                       'zeit' . $sx => date('c', $ac_jetzt), 'objekte' . $sx => implode(',', $objekte)));
        // Sofort senden (A10), wie in cam_snapshot().
        cam_mqtt_zustand();
        cam_webhooks($name, $anlass, $objekte, $id);
        if (cam_cleanup() > 0) { cam_mqtt_zustand(); }
        return array(1, basename($dir) . ' (' . $n . ' Bilder'
            . ($objekte ? ', ' . implode(', ', $objekte) : '') . ')');
    }
    /* Kam kein Bild an, bleibt kein leerer Serienordner stehen (C6): er
       zaehlte in CLIPS und erschien in der Galerie als Serie ohne Bild. */
    @rmdir($dir);
    cam_cleanup();
    return array(0, 'Keine Bilder erhalten');
}

/**
 * Archiv aufraeumen: nach Alter UND nach Hoechstzahl je Archiv.
 * Die jeweils neuesten Dateien bleiben immer erhalten.
 */
/**
 * Die Lage des Archivs gegen die drei Grenzen.
 *
 * Anlass: am 08.09.2026 fragte der Hausherr, warum "Alte Aufnahmen jetzt
 * aufraeumen" nichts tut. Die Antwort war richtig - nach keiner der drei
 * Grenzen war etwas alt (Aufbewahrung 90 Tage, aelteste Aufnahme 20 Tage;
 * Anzahl und Groesse standen auf 0, also unbegrenzt) - aber die Meldung
 * "0 alte Aufnahmen entfernt" sagte das nicht. Eine Zahl ohne ihren Grund
 * ist keine Auskunft.
 *
 * Rein lesend.
 */
function cam_aufraeum_lage()
{
    $cfg = cam_config();
    $aus = array(
        'tage'    => (int) $cfg['keep_days'],
        'anzahl'  => (int) $cfg['keep_max'],
        'mb'      => (int) $cfg['keep_mb'],
        'dateien' => 0,
        'bytes'   => 0,
        'film_bytes' => 0,     // Zeitraffer-Filme: zaehlen nicht zur Grenze und werden nicht geloescht
        'voll'    => 0,        // die vollste Reihe, gezaehlt wie in cam_cleanup(): je Kamera Bilder und Zeitraffer, die Bildserien aller Kameras zusammen
        'aeltestes' => 0,      // Unix-Zeit, 0 = keine Datei
    );
    $serien = 0;
    foreach (cam_kameras() as $id) {
        $sx = cam_sx($id);
        foreach (array('/bilder' . $sx . '/*.jpg', '/timelapse' . $sx . '/*.jpg',
                       '/clips' . $sx . '/*/*.jpg') as $i => $muster) {
            $treffer = glob(cam_datadir() . $muster) ?: array();
            if ($i < 2) { $aus['voll'] = max($aus['voll'], count($treffer)); }
            foreach ($treffer as $f) {
                $aus['dateien']++;
                $aus['bytes'] += (int) @filesize($f);
                $m = (int) @filemtime($f);
                if ($m > 0 && ($aus['aeltestes'] === 0 || $m < $aus['aeltestes'])) {
                    $aus['aeltestes'] = $m;
                }
            }
        }
        $serien += count(glob(cam_ordner($id, 'clips') . '/*', GLOB_ONLYDIR) ?: array());
        $aus['film_bytes'] += (int) @filesize(cam_zeitraffer_video($id) ?: '/dev/null');
    }
    $aus['voll'] = max($aus['voll'], $serien);
    $aus['fremd'] = array();     // Ordner von Kameraplaetzen, auf denen keine Kamera mehr steht: Anzahl und Bytes
    for ($id = 2; $id <= CAM_MAX; $id++) {
        if (in_array($id, cam_kameras(), true)) { continue; }
        foreach (array('bilder' => '/*.jpg', 'timelapse' => '/*', 'clips' => '/*/*.jpg') as $art => $muster) {
            $treffer = glob(cam_ordner($id, $art) . $muster) ?: array();
            if ($treffer) { $aus['fremd'][$art . cam_sx($id)] = array(count($treffer), array_sum(array_map(function ($f) { return (int) @filesize($f); }, $treffer))); }
        }
    }
    $aus['alter_tage'] = $aus['aeltestes'] > 0
        ? (int) floor((time() - $aus['aeltestes']) / 86400) : -1;
    /* Wuerde ueberhaupt eine der drei Grenzen greifen? Die Frage beantwortet
       die Meldung nach dem Knopfdruck - und der Reiter, auch ohne Knopfdruck. */
    $aus['greift'] = ($aus['tage'] > 0 && $aus['alter_tage'] >= $aus['tage'])
        || ($aus['anzahl'] > 0 && $aus['voll'] > $aus['anzahl'])
        || ($aus['mb'] > 0 && $aus['bytes'] > $aus['mb'] * 1024 * 1024);
    return $aus;
}

/** Die neuesten zuerst. Aufnahmen aus der Zukunft (Uhr zurueckgestellt) stehen hinter denen des letzten Tages. */
function cam_neueste_zuerst(array $pfade)
{
    $jetzt = time();
    $r = array();
    foreach ($pfade as $f) {
        $m = (float) @filemtime($f);
        $r[$f] = $m + ($m > $jetzt + 5 ? 1e11 : ($m > $jetzt - 86400 ? 2e11 : 0.0));
    }
    arsort($r, SORT_NUMERIC);
    return array_keys($r);
}

function cam_cleanup()
{
    $cfg = cam_config();
    /* Geloescht wird nur nach eingestellten Grenzen, nie nach Vorgabewerten
       allein (siehe cam_config_eingerichtet). cam_config() hat davor die
       Gelegenheit, aus der Zweitschrift zu heilen. */
    if (!cam_config_eingerichtet()) {
        cam_log('Aufraeumen ausgelassen: keine eingerichtete Konfiguration (cam.json fehlt, ist leer oder {}).');
        return 0;
    }
    $tage = (int) $cfg['keep_days'];          // 0 = unbegrenzt
    $max = (int) $cfg['keep_max'];            // 0 = unbegrenzt
    $grenze = $tage > 0 ? time() - $tage * 86400 : 0;
    $weg = 0;

    /* Ueber ALLE Kameras: jede hat ihre eigenen Ordner (bilder, bilder2, ...),
       die Grenzen gelten aber fuer das Archiv als Ganzes - sonst muesste man
       sie je Kamera pflegen, und die Karte ist trotzdem nur einmal voll. */
    $ac_muster = array();
    foreach (cam_kameras() as $ac_id) {
        $ac_s = cam_sx($ac_id);
        $ac_muster[] = '/bilder' . $ac_s . '/*.jpg';
        $ac_muster[] = '/timelapse' . $ac_s . '/*.jpg';
    }
    foreach ($ac_muster as $muster) {
        $dateien = glob(cam_datadir() . $muster) ?: array();
        if ($grenze > 0) {
            /* Die neueste Datei bleibt IMMER stehen, auch wenn sie aelter ist
               als die Aufbewahrungszeit. Bis 1.9.7 loeschte die Altersschleife
               ohne Mindestbestand: nach einem Kameraausfall ueber die
               Aufbewahrungszeit hinweg war das Archiv leer, und
               letztesbild.json zeigte auf eine Datei, die es nicht mehr gab.
               README und Kommentar sagen das Gegenteil zu. */
            foreach (array_slice(cam_neueste_zuerst($dateien), 1) as $f) {
                if ((int) @filemtime($f) < $grenze) {
                    @unlink($f);
                    $weg++;
                }
            }
            $dateien = glob(cam_datadir() . $muster) ?: array();
        }
        if ($max > 0 && count($dateien) > $max) {
            foreach (array_slice(cam_neueste_zuerst($dateien), $max) as $f) {
                @unlink($f);
                $weg++;
            }
        }
    }

    $clips = array();
    foreach (cam_kameras() as $ac_id) {
        foreach (glob(cam_ordner($ac_id, 'clips') . '/*', GLOB_ONLYDIR) ?: array() as $ac_c) {
            $clips[] = $ac_c;
        }
    }
    if ($grenze > 0) {
        $neueste = array();     // je Kamera bleibt die neueste Serie stehen, wie bei den Bildern
        foreach (cam_neueste_zuerst($clips) as $d) {
            if (!isset($neueste[dirname($d)])) { $neueste[dirname($d)] = $d; continue; }
            if ((int) @filemtime($d) < $grenze) {
                foreach (glob($d . '/*') ?: array() as $f) {
                    @unlink($f);
                }
                @rmdir($d);
                $weg++;
            }
        }
        $clips = array();
        foreach (cam_kameras() as $ac_id) {
            foreach (glob(cam_ordner($ac_id, 'clips') . '/*', GLOB_ONLYDIR) ?: array() as $ac_c) {
                $clips[] = $ac_c;
            }
        }
    }
    if ($max > 0 && count($clips) > $max) {
        foreach (array_slice(cam_neueste_zuerst($clips), $max) as $d) {
            foreach (glob($d . '/*') ?: array() as $f) {
                @unlink($f);
            }
            @rmdir($d);
            $weg++;
        }
    }
    /* Dritte Grenze: die Groesse.
       Alter und Anzahl sagen nichts darueber, wie voll die Karte ist - ein
       Bild einer 4-Megapixel-Kamera ist ein Vielfaches eines Bildes im
       Nebenstrom. Ab Werk 0, also unbegrenzt: ein Vorgabewert, der loescht,
       erreicht sonst jede bestehende Anlage beim Update. */
    $mb = (int) $cfg['keep_mb'];
    if ($mb > 0) {
        $alle = array();
        foreach (cam_kameras() as $ac_id) {
            $ac_s = cam_sx($ac_id);
            foreach (array('/bilder' . $ac_s . '/*.jpg', '/timelapse' . $ac_s . '/*.jpg',
                           '/clips' . $ac_s . '/*/*.jpg') as $muster) {
                foreach (glob(cam_datadir() . $muster) ?: array() as $f) {
                    $alle[$f] = 1;
                }
            }
        }
        $summe = 0;
        foreach (array_keys($alle) as $f) { $summe += (int) @filesize($f); }
        $ziel = $mb * 1024 * 1024;
        if ($summe > $ziel) {
            $geleert = array();
            foreach (array_reverse(cam_neueste_zuerst(array_keys($alle))) as $f) {
                if ($summe <= $ziel || count($alle) <= 1) { break; }
                $summe -= (int) @filesize($f);
                @unlink($f);
                unset($alle[$f]);
                $geleert[dirname($f)] = 1;
                $weg++;
            }
            // Leergeraeumte Serienordner mitnehmen; ein frischer leerer gehoert einer Serie, die gerade beginnt.
            foreach (cam_kameras() as $ac_id) {
                foreach (glob(cam_ordner($ac_id, 'clips') . '/*', GLOB_ONLYDIR) ?: array() as $d) {
                    if (!glob($d . '/*.jpg') && (isset($geleert[$d]) || abs(time() - (int) @filemtime($d)) > 600)) { @rmdir($d); }
                }
            }
        }
    }

    if ($weg > 0) {
        foreach (cam_kameras() as $ac_id) { @unlink(cam_schaubild_index_datei($ac_id)); }
        cam_log('Aufraeumen: ' . $weg . ' Aufnahmen entfernt (Alter: '
            . ($tage > 0 ? $tage . ' Tage' : 'unbegrenzt') . ', Hoechstzahl: '
            . ($max > 0 ? $max : 'unbegrenzt') . ')');
    }
    return $weg;
}

/* ---------------- Zeitraffer ---------------- */

/**
 * Ein Bild fuer den Zeitraffer aufnehmen (Dateiname = Datum) und - falls
 * ffmpeg vorhanden ist - daraus "zeitraffer.mp4" neu erzeugen.
 */
function cam_timelapse($id = 1)
{
    list($body, $weg, $err) = cam_fetch_jpeg($id);
    if ($body === false) {
        cam_log('FEHLER Zeitraffer ' . cam_kname($id) . ': ' . $err);
        return array(0, $err);
    }
    $dir = cam_ordner_anlegen($id, 'timelapse');
    $name = date('Y-m-d') . '.jpg';
    // Unteilbar (C6), wie Schnappschuss und Bildserie.
    if (!cam_schreibe_unteilbar($dir . '/' . $name, $body)) {
        // Bis 1.9.8 meldete diese Funktion auch dann Erfolg, wenn nichts
        // geschrieben wurde - die Oberflaeche sagte dann "aufgenommen".
        cam_log('FEHLER: Zeitrafferbild konnte nicht gespeichert werden: ' . $dir . '/' . $name);
        return array(0, 'Zeitrafferbild konnte nicht gespeichert werden');
    }
    cam_log('Zeitraffer-Bild gespeichert (' . cam_kname($id) . '): ' . $name);
    $film = cam_timelapse_video($id);
    cam_cleanup();
    return array(1, $name . ($film ? ' (Video neu erzeugt)' : ''));
}

/**
 * Erzeugt zeitraffer.mp4 aus allen Zeitrafferbildern einer Kamera - nur wenn
 * ffmpeg da ist.
 *
 * Seit 1.9.32 (A9, E3; Entwurf E-E15):
 *   - das Video liegt im ARCHIV (Ordner timelapse<n>, cam_zeitraffer_pfad()),
 *     abrufbar ueber cam.php?video=1[&kamera=n] hinter dem Stromkennwort - bis
 *     1.9.31 lag es offen im unangemeldeten Webordner (zeitraffer<n>.mp4);
 *   - die Liste ist je Lauf eine eigene Datei (tempnam statt fester liste.txt),
 *     ffmpeg schreibt in eine Nebendatei, umbenannt wird nur bei Erfolg
 *     (Rueckgabewert 0, Datei > 0 Byte) - ein abgebrochener Lauf hinterliess
 *     bis 1.9.31 ein halbes Video unter der festen Adresse;
 *   - ffmpeg laeuft ohne Schale (proc_open mit Feld) und hoechstens 300 s
 *     (timeout -k 5 300); eine Sperre je Kamera verhindert einen zweiten
 *     gleichzeitigen Lauf.
 */
function cam_timelapse_video($id = 1)
{
    $ff = cam_ffmpeg();
    if ($ff === '') {
        return 0;
    }
    $dir = cam_ordner($id, 'timelapse');
    $bilder = glob($dir . '/*.jpg') ?: array();
    if (count($bilder) < 2) {
        return 0;
    }
    sort($bilder);
    $p = cam_paths();
    if (!is_dir($p['tmp'])) {
        @mkdir($p['tmp'], 0775, true);
    }
    $sp = @fopen($p['tmp'] . '/timelapse' . cam_sx($id) . '.lock', 'ce');
    if ($sp !== false && !flock($sp, LOCK_EX | LOCK_NB)) {
        fclose($sp);
        cam_log('Zeitraffer-Video (' . cam_kname($id) . '): ein Lauf ist schon im Gange - kein zweiter.');
        return 0;
    }
    $liste = @tempnam($dir, 'liste');
    $txt = '';
    foreach ($bilder as $b) {
        $txt .= "file '" . str_replace("'", "'\\''", $b) . "'\nduration 0.4\n";
    }
    $txt .= "file '" . str_replace("'", "'\\''", end($bilder)) . "'\n";
    $ziel = cam_zeitraffer_pfad($id);
    $neben = $ziel . '.' . getmypid() . '.neu.mp4';
    $rc = -1;
    $fehler = '';
    if ($liste !== false && @file_put_contents($liste, $txt) === strlen($txt)) {
        $befehl = array('timeout', '-k', '5', '300', $ff, '-nostdin', '-y', '-loglevel', 'error',
            '-f', 'concat', '-safe', '0', '-i', $liste, '-vf', 'scale=1280:-2,format=yuv420p', '-r', '25', $neben);
        $rohre = array();
        $pr = @proc_open($befehl, array(0 => array('file', '/dev/null', 'r'), 1 => array('file', '/dev/null', 'w'),
                                        2 => array('pipe', 'w')), $rohre);
        if (is_resource($pr)) {
            $fehler = (string) stream_get_contents($rohre[2]);
            fclose($rohre[2]);
            $rc = proc_close($pr);
        } else {
            $fehler = 'ffmpeg liess sich nicht starten';
        }
    } else {
        $fehler = 'Liste nicht geschrieben';
    }
    if (is_string($liste) && is_file($liste)) {
        @unlink($liste);
    }
    clearstatcache(true, $neben);
    $ok = ($rc === 0 && is_file($neben) && (int) @filesize($neben) > 0 && @rename($neben, $ziel));
    if (!$ok && is_file($neben)) {
        @unlink($neben);
    }
    if ($sp !== false) {
        flock($sp, LOCK_UN);
        fclose($sp);
    }
    if ($ok) {
        cam_log('Zeitraffer-Video erzeugt aus ' . count($bilder) . ' Bildern (' . cam_kname($id) . ')');
        return 1;
    }
    $zeilen = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $fehler)), 'strlen'));
    cam_log('FEHLER Zeitraffer-Video (' . cam_kname($id) . ', rc ' . (int) $rc . '): '
        . ($zeilen ? $zeilen[count($zeilen) - 1] : 'ohne Meldung') . ' - das bisherige Video bleibt.');
    return 0;
}

/* ---------------- KI-Objekterkennung ---------------- */

/**
 * Bild an einen Erkennungsdienst schicken (CodeProject.AI oder DeepStack -
 * beide nehmen dieselbe Form entgegen: POST mit Feld "image").
 * Rueckgabe: Liste erkannter Objekte, z. B. array('person', 'car').
 */
function cam_ai($datei)
{
    $cfg = cam_config();
    $url = trim((string) $cfg['ai_url']);
    if ($url === '' || !is_file($datei) || !function_exists('curl_init')) {
        return array();
    }
    $min = max(1, min(99, (int) $cfg['ai_min'])) / 100;
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    // Beides gehoert gesetzt, nicht nur die Gesamtzeit: ohne
    // CONNECTTIMEOUT gilt die Vorgabe des Systems.
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, array(
        'image' => new CURLFile($datei, 'image/jpeg', basename($datei)),
        'min_confidence' => (string) $min,
    ));
    $antwort = curl_exec($ch);
    $fehler = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if (PHP_VERSION_ID < 80000) { curl_close($ch); }
    if ($antwort === false) {
        cam_log('FEHLER Objekterkennung: ' . $fehler);
        return array();
    }
    $d = @json_decode((string) $antwort, true);
    if ($code >= 400 || !is_array($d) || (isset($d['success']) && !$d['success'])) {
        $grund = is_array($d) && isset($d['error']) && is_string($d['error']) ? ': ' . substr($d['error'], 0, 120) : (is_array($d) ? '' : ', kein JSON');
        cam_log_selten('ki_antwort', 'FEHLER Objekterkennung: HTTP ' . $code . $grund . ' (hoechstens einmal je Stunde gemeldet)');
        return array();
    }
    if (empty($d['predictions'])) {
        return array();
    }
    $objekte = array();
    foreach ((array) $d['predictions'] as $p) {
        $konf = isset($p['confidence']) ? (float) $p['confidence'] : 0;
        $label = isset($p['label']) ? (string) $p['label'] : '';
        if ($label !== '' && $konf >= $min && !in_array($label, $objekte, true)) {
            $objekte[] = $label;
        }
    }
    return $objekte;
}

/* ---------------- Webhooks ---------------- */

/** Nach jeder Aufnahme aufgerufen: Webhook 1 als POST/JSON, Webhook 2 als GET. */
/**
 * Die Nutzlast von Webhook 1 - die EINZIGE Stelle, an der ihre Felder
 * stehen. cam_webhook_felder() liest die Namen daraus ab, damit die
 * Oberflaeche keine zweite, von Hand gepflegte Liste zeigt. Bis 1.9.16
 * standen fuenf von sieben Namen in den Sprachdateien, und die englische
 * Fassung hatte sie mituebersetzt (image, file, trigger ...) - Namen, die
 * es an keinem Endpunkt gibt.
 */
function cam_webhook_daten($name, $anlass, $objekte, $id = 1, $bildurl = '')
{
    return array('bild' => $bildurl, 'datei' => $name, 'anlass' => $anlass,
                 'objekte' => $objekte, 'zeit' => date('c'),
                 'kamera' => (int) $id, 'kameraname' => cam_kname($id));
}

/** Die Feldnamen der Webhook-1-Nutzlast, gerechnet statt aufgezaehlt. */
function cam_webhook_felder()
{
    return array_keys(cam_webhook_daten('', '', array(), 1));
}

/** Die Parameter, die Webhook 2 an seine Adresse anhaengt. */
function cam_webhook2_parameter()
{
    return array('bild', 'anlass', 'objekte');
}

function cam_webhooks($name, $anlass, $objekte, $id = 1)
{
    $cfg = cam_config();
    // Eine Quelle fuer die Adresse - siehe cam_bildurl().
    $bildurl = cam_bildurl($id);
    $daten = cam_webhook_daten($name, $anlass, $objekte, $id, $bildurl);
    if (trim((string) $cfg['webhook1']) !== '' && function_exists('curl_init')) {
        $ch = curl_init(trim((string) $cfg['webhook1']));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($daten));
        /* Der Rueckgabewert wird gelesen. Bis 1.9.16 stand hier nur
           curl_exec($ch); - ein Empfaenger, der seit Wochen nicht
           erreichbar ist, hinterliess dieselbe Zeile wie ein geglueckter
           Aufruf. Bei einem Aufruf nach aussen ist das Protokoll die
           einzige Stelle, an der ein Ausfall stehen kann. */
        $ac_a = curl_exec($ch);
        $ac_c = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ac_f = curl_error($ch);
        if (PHP_VERSION_ID < 80000) { curl_close($ch); }
        if ($ac_a === false || $ac_c < 200 || $ac_c >= 300) {
            cam_log('Webhook 1 fehlgeschlagen: HTTP ' . $ac_c
                    . ($ac_f !== '' ? ' (' . $ac_f . ')' : ''));
        } else {
            cam_log('Webhook 1: HTTP ' . $ac_c);
        }
    }
    if (trim((string) $cfg['webhook2']) !== '') {
        $u = trim((string) $cfg['webhook2']);
        $u .= (strpos($u, '?') === false ? '?' : '&') . 'bild=' . rawurlencode($bildurl)
            . '&anlass=' . rawurlencode($anlass)
            . ($objekte ? '&objekte=' . rawurlencode(implode(',', $objekte)) : '');
        list($ac_b, $ac_c, $ac_f) = cam_http($u, 8);
        if ($ac_b === false || (int) $ac_c < 200 || (int) $ac_c >= 300) {
            cam_log('Webhook 2 fehlgeschlagen: HTTP ' . (int) $ac_c
                    . ($ac_f !== '' ? ' (' . $ac_f . ')' : ''));
        } else {
            cam_log('Webhook 2: HTTP ' . (int) $ac_c);
        }
    }
}

/** Verbindungstest: liefert Klartext-Ergebnis fuer die Oberflaeche. */
function cam_test($id = 1)
{
    $cfg = cam_kcfg($id);
    if (trim((string) $cfg['host']) === '') {
        return 'FEHLER: Es ist keine Kamera-Adresse eingetragen.';
    }
    /* Denselben Weg gehen wie der Ernstfall.
     *
     * Bis 1.9.7 rief diese Funktion fest cam_url('SNAPSHOT') mit Zugangsdaten
     * in der URL auf und ignorierte damit die Einstellung "Anmeldeverfahren",
     * die hinterlegte vollstaendige URL, den eigenen Schnappschuss-Befehl und
     * den gemerkten Weg. Bei einer Kamera, die Digest verlangt oder eine
     * hinterlegte URL braucht, meldete "Verbindung pruefen" FEHLER, waehrend
     * Schnappschuesse tadellos liefen - und der Text schickte den Anwender zu
     * Benutzer und Passwort, wo nichts falsch war.
     */
    $start = cam_uhr();
    list($body, $weg, $err) = cam_fetch_jpeg($id);
    $ms = round((cam_uhr() - $start) * 1000);
    if ($body === false || $body === '') {
        return 'FEHLER: ' . ($err !== '' ? $err : cam_t('TEST.E_KEINE_ANTWORT'))
             . ' - Adresse, Benutzer und Passwort pruefen. Der Knopf "Diagnose" '
             . 'probiert alle Befehls- und Anmeldevarianten durch.';
    }
    return 'OK: Bild erhalten (' . round(strlen($body) / 1024) . ' kB in ' . $ms . ' ms). '
         . 'Verwendeter Weg: ' . $weg;
}

/* ==================================================================
 * Eine BESTIMMTE gespeicherte Aufnahme ausliefern
 *
 * Bis 1.9.7 gab es nur letztesbild.jpg. Die Galerie im Reiter Aufnahmen zeigte
 * deshalb zwoelfmal dieselbe Datei, und aus einer Bildserie war kein einziges
 * Bild erreichbar - obwohl die Serie als eigene Funktion angepriesen wird.
 *
 * Ein Endpunkt, der Dateinamen entgegennimmt, ist der klassische Ort fuer
 * einen Pfadausbruch. Deshalb zwei Wachen, nicht eine:
 *   - eine POSITIVLISTE: der Name muss dem Muster entsprechen, das dieses
 *     Plugin selbst erzeugt. Was nicht hineinpasst, wird abgewiesen, nicht
 *     zurechtgebogen.
 *   - danach realpath(): der aufgeloeste Pfad MUSS unterhalb des
 *     Datenverzeichnisses liegen. Ein Muster allein reicht nicht, wenn das
 *     Dateisystem Verknuepfungen kennt.
 * ================================================================== */

/** Ist das der Name einer eigenen Aufnahme? Bild Ymd_His-mmm_anlass.jpg, Serie (Ordner) Ymd_His_anlass, Zeitraffer Y-m-d.jpg. */
function cam_archivname($art, $name)
{
    $m = array('bild' => '/^\d{8}_\d{6}-\d{3}_[a-z0-9]*\.jpg\z/i', 'serie' => '/^\d{8}_\d{6}_[a-z0-9]*\z/i', 'zeitraffer' => '/^\d{4}-\d{2}-\d{2}\.jpg\z/');
    return isset($m[$art]) && preg_match($m[$art], $name) === 1;
}

/**
 * Loest eine Anfrage in einen Dateipfad auf - oder gibt '' zurueck.
 * $art: 'bild' | 'zeitraffer' | 'serie'
 */
function cam_archivdatei($art, $name, $nr = 0, $id = 1)
{
    if (!is_string($art) || !is_string($name)) {
        return '';
    }
    $wurzel = realpath(cam_datadir());
    if ($wurzel === false) {
        return '';
    }
    // Der Ordner traegt die Kennziffer der Kamera: bilder, bilder2, ...
    $sx = cam_sx($id);
    $pfad = '';
    if (!cam_archivname($art, $name)) {
        return '';
    } elseif ($art === 'bild') {
        $pfad = $wurzel . '/bilder' . $sx . '/' . $name;
    } elseif ($art === 'zeitraffer') {
        $pfad = $wurzel . '/timelapse' . $sx . '/' . $name;
    } else {
        $n = (int) $nr;
        if ($n < 1 || $n > 999) {
            return '';
        }
        $pfad = $wurzel . '/clips' . $sx . '/' . $name . '/' . sprintf('%03d', $n) . '.jpg';
    }
    if ($pfad === '' || !is_file($pfad)) {
        return '';
    }
    $echt = realpath($pfad);
    // Der aufgeloeste Pfad muss unterhalb des Datenverzeichnisses liegen.
    if ($echt === false || strpos($echt, $wurzel . DIRECTORY_SEPARATOR) !== 0) {
        return '';
    }
    return $echt;
}

/* ---------------- Zustand fuer Loxone ---------------- */

/**
 * ERREICHBAR mit Altersgrenze (Entscheidung 6 vom 29.09.2026, C7).
 *
 * Der Wert kommt aus betrieb.json, geschrieben vom Minutentakt. Steht der
 * Takt, blieb dort bis 1.9.22 "erreichbar" stehen, und der Endpunkt meldete
 * ERREICHBAR=1 bei HERZ=2880 (zwei Tage ohne Pruefung, gemessen). Jetzt gilt:
 * ist die letzte Pruefung aelter als das Dreifache von pruef_minuten, heisst
 * das 0. OK behaelt seine Bedeutung "Adresse eingetragen", HERZ steht
 * unveraendert daneben. Bei ausgeschalteter Pruefung (Takt 0) und vor der
 * ersten Pruefung (-1) bleibt der gespeicherte Wert.
 *
 * Rueckgabe: array(Wert, veraltet ja/nein).
 */
function cam_erreichbar_gealtert(array $b, $takt)
{
    $w = isset($b['erreichbar']) ? (int) $b['erreichbar'] : -1;
    $takt = (int) $takt;
    if ($w === -1 || $takt <= 0) {
        return array($w, false);
    }
    $ts = (isset($b['geprueft']) && (string) $b['geprueft'] !== '') ? strtotime((string) $b['geprueft']) : false;
    if ($ts === false || $ts <= 0 || abs(time() - $ts) > 3 * $takt * 60) {
        return array(0, true);
    }
    return array($w, false);
}

function cam_state($id = 1)
{
    $cfg = cam_kcfg($id);
    $letzte = cam_json_lesen(cam_kdatei($id, 'letztesbild', 'json'));
    $bilder = glob(cam_ordner($id, 'bilder') . '/*.jpg') ?: array();
    $clips = glob(cam_ordner($id, 'clips') . '/*', GLOB_ONLYDIR) ?: array();
    /* strtotime() liefert bei einem unlesbaren Zeitstempel false, und
       time() - false ist time(): daraus wurden gemessen 29 785 405 Minuten,
       also rund 57 Jahre. Die Zahl sah plausibel aus und ging so an Loxone.
       Ein nicht lesbarer Zeitstempel ist kein Alter, sondern keines. */
    $alter = -1;
    if (is_array($letzte) && !empty($letzte['zeit'])) {
        $ac_ts = strtotime((string) $letzte['zeit']);
        if ($ac_ts !== false && $ac_ts > 0) {
            $alter = abs((int) round((time() - $ac_ts) / 60));
        }
    }
    $tl = glob(cam_ordner($id, 'timelapse') . '/*.jpg') ?: array();
    $b = cam_betrieb($id);
    /* Wie lange ist der letzte Minutentakt her? -1 = noch nie gelaufen.
       Daran erkennt Loxone einen stehengebliebenen Cron, ohne dass sich
       sonst ein Wert aendern muesste. */
    $herz = -1;
    $ac_hs = cam_herzstand();
    if ($ac_hs !== '') {
        $ac_h = strtotime($ac_hs);
        if ($ac_h !== false && $ac_h > 0) {
            $herz = abs((int) round((time() - $ac_h) / 60));
        }
    }
    $ac_eg = cam_erreichbar_gealtert($b, isset($cfg['pruef_minuten']) ? $cfg['pruef_minuten'] : 0);
    return array(
        'ok' => trim((string) $cfg['host']) !== '' ? 1 : 0,
        'erreichbar' => (int) $ac_eg[0],
        'erreichbar_veraltet' => $ac_eg[1] ? 1 : 0,
        'fehler' => (int) $b['fehler'],
        'grund' => (string) $b['grund'],
        'geprueft' => (string) $b['geprueft'],
        'herz_min' => $herz,
        'objekte' => is_array($letzte) && !empty($letzte['objekte']) ? (array) $letzte['objekte'] : array(),
        'person' => is_array($letzte) && !empty($letzte['objekte']) && in_array('person', (array) $letzte['objekte'], true) ? 1 : 0,
        'timelapse' => count($tl),
        'letztes_bild' => isset($letzte['datei']) ? (string) $letzte['datei'] : '',
        'letzter_anlass' => isset($letzte['anlass']) ? (string) $letzte['anlass'] : '',
        'alter_min' => $alter,
        'bilder' => count($bilder),
        'clips' => count($clips),
        'push' => empty($cfg['notify']['push']) ? 0 : 1,
        'kamera' => (int) $id,
        'name' => cam_kname($id),
        'zeit' => date('c'),
    );
}

/** Push-Fenster: nach einer Aufnahme fuer X Minuten aktiv (0->1-Flanke in Loxone). */
/**
 * Laeuft gerade ein Test-Push? (5 Minuten lang nach ?ptest=1)
 *
 * Liegt in /tmp - auf einem LoxBerry ist das eine RAM-Scheibe, die Datei
 * beruehrt die SD-Karte also nicht. Eine Datenbank fuer ein Flag mit einer
 * Zahl darin waere ein Dienst mehr, der laufen und ausfallen kann.
 */
function cam_ptest_active()
{
    $f = cam_paths()['tmp'] . '/ptest';
    if (!is_file($f)) {
        return 0;
    }
    if (abs(time() - (int) @file_get_contents($f)) > 300) {
        @unlink($f);
        return 0;
    }
    return 1;
}

function cam_push_active($id = 1)
{
    $cfg = cam_config();
    if (empty($cfg['notify']['push'])) {
        return 0;
    }
    $letzte = cam_json_lesen(cam_kdatei($id, 'letztesbild', 'json'));
    if (!is_array($letzte) || empty($letzte['zeit'])) {
        return 0;
    }
    $min = max(1, (int) $cfg['notify']['push_minutes']);
    $ac_z = strtotime((string) $letzte['zeit']);
    if ($ac_z === false || $ac_z <= 0) {
        return 0;
    }
    $nah = abs(time() - $ac_z) < $min * 60;
    $f = cam_paths()['tmp'] . '/push_vorbei' . cam_sx($id) . '.txt';
    $vorbei = is_file($f) && @file_get_contents($f) === (string) $letzte['zeit'];
    if (!$nah && !$vorbei && $ac_z > time()) { @file_put_contents($f, (string) $letzte['zeit'], LOCK_EX); }     // Uhr zurueckgestellt: diese Aufnahme meldet nie wieder
    return $nah && !$vorbei ? 1 : 0;
}

/* ---------------- MQTT (LoxBerry MQTT Gateway) ---------------- */

/* ==================================================================
 * Feldtabelle - EINE Quelle fuer Statuszeile, MQTT-Themen und Vorlage
 *
 * Drei Stellen, die dieselben Felder aufzaehlen, laufen frueher oder spaeter
 * auseinander; dann stimmt die Vorlage nicht mehr zur Wirklichkeit, und der
 * Anwender sucht den Fehler in Loxone Config.
 * ================================================================== */

/** name => array(analog, min, max, Sprachschluessel, Einheit fuer Loxone, ueber MQTT) */
function cam_basisfelder()
{
    /* Neue Felder werden HINTEN angehaengt. Wer die Reihenfolge aendert,
       aendert nichts an den Namen - die Statuszeile sucht mit fuehrendem
       Semikolon nach dem Namen, nicht nach der Stelle. Trotzdem bleibt die
       Reihenfolge stabil, damit ein Bildschirmfoto von gestern noch passt.

       Die letzte Spalte: gilt das Feld je Kamera (1) oder fuer das ganze
       Plugin (0)? Ein Test-Push und ein Minutentakt gibt es einmal - stuenden
       sie je Kamera da, saehe man auf einer Anlage mit vier Kameras viermal
       denselben Wert und hielte ihn fuer vier Messungen. */
    /* Achte Spalte: geht das Thema RETAINED hinaus? Hausstandard seit
       03.09.2026 (Regeln/07): Zustaende retained, Messwerte mit Zeitbezug
       nicht, das Lebenszeichen nie. Am 06.09.2026 am laufenden Gateway
       gemessen, dass "retain <thema> <wert>" auf demselben UDP-Weg wirkt wie
       "publish" (mqttgateway.pl, sub udpin, Zeilen 224-228 und 353).

       ALTER stand von 1.9.19 bis 1.9.31 in der sechsten Spalte auf 0: der
       Wert aendert sich jede Minute und kam am Doppelt-senden-Filter immer
       vorbei (gemessen: acti/ALTER 47, eine Minute spaeter 48). Seit 1.9.32
       (Entscheidung 2, E-E8) geht ALTER wieder ueber MQTT - fluechtig (achte
       Spalte 0), unter Gateway V2 ist ein Datagramm je Minute und Kamera
       unerheblich, und das Musterprojekt nimmt einen schlichten Virtuellen
       Eingang statt einer Formel. Dazu das retained Thema "zeit_unix"
       (Unix-Sekunden, cam_mqtt_zustand_zusatz()) fuer eigene Logik.

       Seit 1.9.22 steht die achte Spalte bei OK, ERREICHBAR, FEHLER,
       PUSHAKTIV und PTEST auf 0 (Regeln/07, Abschnitt 3): OK, ERREICHBAR
       und FEHLER stellt der DIENST fest - aus seiner Konfiguration bzw.
       aus seiner eigenen Abfrage -, nicht die Kamera; PUSHAKTIV und PTEST
       werden allein durch die Uhr falsch. Zurueckbehalten blieben sie nach
       einem Ausfall des Minutentakts als letzter Stand stehen. Die
       Altwerte raeumt cam_mqtt_zustand() ab (cam_mqtt_altlast()). */
    return array(
        'OK'         => array(0, 0, 1, 'FELD.OK', '', 1, 1, 0),
        'ALTER'      => array(1, -1, 100000, 'FELD.ALTER', '<v.1> min', 1, 1, 0),
        /* Fuenfte Spalte: Unit der Vorlage. Die Zaehler tragen seit dem
           B-Nachzug (01.10.2026) "<v.0>" - bis 1.9.26 stand dort "", und am
           virtuellen Eingang stand eine nackte Zahl (Regeln/07). */
        'BILDER'     => array(1, 0, 100000, 'FELD.BILDER', '<v.0>', 1, 1, 1),
        'CLIPS'      => array(1, 0, 100000, 'FELD.CLIPS', '<v.0>', 1, 1, 1),
        'ZEITRAFFER' => array(1, 0, 100000, 'FELD.ZEITRAFFER', '<v.0>', 1, 1, 1),
        'PERSON'     => array(0, 0, 1, 'FELD.PERSON', '', 1, 1, 1),
        'OBJEKTE'    => array(1, 0, 100, 'FELD.OBJEKTE', '<v.0>', 1, 1, 1),
        'PUSH'       => array(0, 0, 1, 'FELD.PUSH', '', 1, 0, 1),
        'PUSHAKTIV'  => array(0, 0, 1, 'FELD.PUSHAKTIV', '', 1, 1, 0),
        'PTEST'      => array(0, 0, 1, 'FELD.PTEST', '', 1, 0, 0),
        'ERREICHBAR' => array(0, -1, 1, 'FELD.ERREICHBAR', '', 1, 1, 0),
        'FEHLER'     => array(1, 0, 100000, 'FELD.FEHLER', '<v.0>', 1, 1, 0),
        'HERZ'       => array(1, -1, 100000, 'FELD.HERZ', '<v.1> min', 0, 0, 0),
        /* Seit 1.9.30 (Welle Bild 20 E3): das Lebenszeichen des Minutentakts, cam_herzzaehler(). Analog,
           nicht ueber MQTT, pluginweit, nicht retained - wie HERZ. */
        'ZAEHLER'    => array(1, -1, 999, 'FELD.ZAEHLER', '<v.0>', 0, 0, 0),
    );
}

/**
 * Die Themen, die kein Feld der Statuszeile sind.
 *
 * Wert: 1 = retained, 0 = nicht. "objekte" (die Liste) steht bewusst auf 0:
 * sie ist im Regelfall LEER, und eine leere retained-Nutzlast loescht das
 * Thema im Broker (mqttgateway.pl, sub udpin: "Delete $udptopic from memory
 * because of empty message"). Die Zahl derselben Sache steht als OBJEKTE
 * daneben und ist nie leer.
 *
 * Seit 1.9.32 (Gruppe 25): "zeit_unix" (Zeitpunkt des letzten Bildes in
 * Unix-Sekunden, -1 ohne Bild) retained wie "zeit" - Entscheidung 2, ein
 * absoluter Zeitstempel, den der Miniserver selbst verrechnet. "zaehler" ist
 * das Lebenszeichen je Minutenlauf, einmal fuer das Plugin, nie retained
 * (E-E7); es ersetzt "online" und "ts" (cam_mqtt_lebenszeichen()).
 */
function cam_mqtt_zusatzthemen()
{
    return array(
        'letztes_bild' => 1,
        'anlass'       => 1,
        'zeit'         => 1,
        'zeit_unix'    => 1,
        'objekte'      => 0,
        'zaehler'      => 0,
    );
}

/**
 * Geht dieses Thema retained hinaus?
 *
 * Unbekannte Schluessel gehen NICHT retained. Ein Thema, das niemand in eine
 * Tabelle eingetragen hat, darf nicht auf Dauer im Broker stehenbleiben.
 * Der Reiter Test zaehlt nach, dass jeder gesendete Schluessel einen Eintrag
 * hat - sonst waere diese Zeile eine stille Ausnahme.
 */
function cam_mqtt_retained($schluessel)
{
    $s = (string) $schluessel;
    $zusatz = cam_mqtt_zusatzthemen();
    $felder = cam_basisfelder();
    if (array_key_exists($s, $zusatz)) {
        return (bool) $zusatz[$s];
    }
    if (isset($felder[$s])) {
        return !empty($felder[$s][7]);
    }
    /* Kennziffer der Kamera abschneiden - aber nur, wenn der Stamm wirklich
       ein Thema ist (dieselbe Falle wie bei cam_regel(): "webhook2" darf
       nicht zu einem Stamm "webhook" werden, den es nicht gibt). */
    if (preg_match('/^(.*?)([2-9][0-9]*)\z/', $s, $m)) {
        $nr = (int) $m[2];
        if ($nr >= 2 && $nr <= CAM_MAX) {
            if (array_key_exists($m[1], $zusatz)) {
                return (bool) $zusatz[$m[1]];
            }
            if (isset($felder[$m[1]])) {
                return !empty($felder[$m[1]][7]);
            }
        }
    }
    return false;
}

/**
 * Die vollstaendige Themenliste: was geht unter welchem Namen hinaus, und
 * welches davon retained?
 *
 * Diese Liste ist die Anleitung. Der Reiter "Einbindung in Loxone" zeigt sie
 * (Namenstabelle, cam_mqtt_namenstabelle()), der Reiter "Test" haelt sie gegen
 * die cam_mqtt()-Aufrufe im Quelltext - sonst waere sie ein Versprechen ohne
 * Deckung (Regeln/07, Anlass Renault: 20 gesendete Themen standen nirgends).
 *
 * Rueckgabe: Thema => array(retained, Sprachschluessel oder Klartext)
 */
function cam_mqtt_themenliste()
{
    $aus = array();
    foreach (cam_felder() as $n => $d) {
        if (!empty($d[5])) {
            $aus[$n] = array(cam_mqtt_retained($n), $d[3]);
        }
    }
    foreach (cam_kameras() as $id) {
        $sx = cam_sx($id);
        foreach (cam_mqtt_zusatzthemen() as $k => $r) {
            // Das Lebenszeichen gibt es einmal, nicht je Kamera.
            if ($k === 'zaehler') { continue; }
            $aus[$k . $sx] = array((bool) $r, 'MQTT.T_' . strtoupper($k));
        }
    }
    $aus['zaehler'] = array(false, 'MQTT.T_ZAEHLER');
    return $aus;
}

/**
 * Welche Themen die cam_mqtt()-Aufrufe im Quelltext wirklich benennen.
 *
 * Gelesen wird der Quelltext, nicht der laufende Zweig: eine Aufnahme
 * passiert vielleicht gerade nicht, ihre Themen gibt es trotzdem.
 * Rueckgabe: array(themenstamm => true) oder array() wenn keine Datei lesbar
 * war - "nicht feststellbar" ist etwas anderes als "keine gefunden".
 */
function cam_mqtt_quelltext_themen()
{
    $p = cam_paths();
    $ordner = $p['ordner'];
    $dateien = array(__FILE__);
    if ($p['lbhome'] !== '') {
        $dateien[] = $p['lbhome'] . '/bin/plugins/' . $ordner . '/cam_cron.php';
    }
    $dateien[] = dirname(dirname(dirname(__FILE__))) . '/bin/cam_cron.php';
    $aus = array();
    $gelesen = 0;
    foreach ($dateien as $d) {
        if (!is_file($d)) { continue; }
        $t = (string) @file_get_contents($d);
        if ($t === '') { continue; }
        $gelesen++;
        if (!preg_match_all('/cam_mqtt\(\s*array\((.*?)\)\s*\)/s', $t, $bl)) { continue; }
        foreach ($bl[1] as $block) {
            if (preg_match_all('/[\'"]([A-Za-z_][A-Za-z0-9_]*)[\'"]\s*(?:\.\s*\$\w+\s*)?=>/', $block, $mm)) {
                foreach ($mm[1] as $k) { $aus[$k] = true; }
            }
        }
    }
    return $gelesen > 0 ? $aus : array();
}

/** Kennt die Thementabelle diesen Schluessel ueberhaupt? (Fuer den Reiter Test.) */
function cam_mqtt_thema_bekannt($schluessel)
{
    $s = (string) $schluessel;
    $zusatz = cam_mqtt_zusatzthemen();
    $felder = cam_basisfelder();
    if (array_key_exists($s, $zusatz) || isset($felder[$s])) {
        return true;
    }
    if (preg_match('/^(.*?)([2-9][0-9]*)\z/', $s, $m)) {
        $nr = (int) $m[2];
        if ($nr >= 2 && $nr <= CAM_MAX
            && (array_key_exists($m[1], $zusatz) || isset($felder[$m[1]]))) {
            return true;
        }
    }
    return false;
}

/**
 * Alle Felder aller eingerichteten Kameras.
 *
 * Kamera 1 behaelt die Namen ohne Nummer - wer eine zweite Kamera ergaenzt,
 * muss an der ersten in Loxone nichts anfassen. Je Feld kommt die Kennziffer
 * der Kamera mit, damit Vorlage und Oberflaeche sagen koennen, um welche es
 * geht.
 *
 * name => array(analog, min, max, Sprachschluessel, Einheit, ueber MQTT, Kamera)
 */
function cam_felder()
{
    $aus = array();
    foreach (cam_kameras() as $id) {
        $sx = cam_sx($id);
        foreach (cam_basisfelder() as $name => $d) {
            if (empty($d[6]) && $id !== 1) {
                continue;   // pluginweites Feld, steht nur bei Kamera 1
            }
            $d[6] = $id;
            $aus[$name . $sx] = $d;
        }
    }
    return $aus;
}

/** Die Feldwerte aus dem aktuellen Zustand. */
/**
 * @param array|null $st    ein schon geholter Zustand
 * @param int        $fuer  zu WELCHER Kamera dieser Zustand gehoert
 *
 * Bis 1.9.16 galt ein uebergebener Zustand immer der Kamera 1. cam.php
 * holt ihn aber fuer die angefragte Kamera: bei ?kamera=2 landete deren
 * Zustand in den Feldern der ersten - gemessen sprang PERSON der Haustuer
 * auf 1, waehrend die Person an der Garage stand.
 */
function cam_werte($st = null, $fuer = 1)
{
    $aus = array();
    $fuer = (int) $fuer;
    foreach (cam_kameras() as $id) {
        $sx = cam_sx($id);
        $s = ($id === $fuer && $st !== null) ? $st : cam_state($id);
        $je = array(
            'OK'         => (int) $s['ok'],
            'ALTER'      => (int) $s['alter_min'],
            'BILDER'     => (int) $s['bilder'],
            'CLIPS'      => (int) $s['clips'],
            'ZEITRAFFER' => (int) $s['timelapse'],
            'PERSON'     => (int) $s['person'],
            'OBJEKTE'    => count($s['objekte']),
            'PUSHAKTIV'  => cam_push_active($id) ? 1 : 0,
            'ERREICHBAR' => (int) $s['erreichbar'],
            'FEHLER'     => (int) $s['fehler'],
        );
        foreach ($je as $k => $v) {
            $aus[$k . $sx] = $v;
        }
        if ($id === 1) {
            // Pluginweit, nicht je Kamera.
            $aus['PUSH'] = (int) $s['push'];
            $aus['PTEST'] = cam_ptest_active() ? 1 : 0;
            $aus['HERZ'] = (int) $s['herz_min'];
            $aus['ZAEHLER'] = cam_herzzaehler();
        }
    }
    /* Die Reihenfolge der Statuszeile folgt der Feldtabelle, nicht der
       Reihenfolge, in der die Werte entstanden sind. */
    $sortiert = array();
    foreach (cam_felder() as $name => $d) {
        $sortiert[$name] = isset($aus[$name]) ? $aus[$name] : 0;
    }
    return $sortiert;
}

/**
 * Die Statuszeile fuer den Miniserver.
 *
 * Jedem Feld geht ein Semikolon voran, und die Befehlserkennungen in der
 * Vorlage suchen ebenfalls mit fuehrendem Semikolon. Grund: Loxone sucht die
 * Zeichenkette woertlich und nimmt den ERSTEN Treffer. Ohne Semikolon faende
 * "PUSH=" auch die Stelle in "PUSHAKTIV=" - solange PUSH vorher in der Zeile
 * steht, faellt das nicht auf, aber sobald sich die Reihenfolge einmal
 * aendert, stuende der falsche Wert im Eingang.
 */
function cam_zeile($st = null, $fuer = 1)
{
    $teile = array('ACTI');
    foreach (cam_werte($st, $fuer) as $k => $v) { $teile[] = $k . '=' . $v; }
    return implode(';', $teile);
}

/**
 * Alle Statuswerte per MQTT veroeffentlichen - aber nur, was sich geaendert hat.
 *
 * Wird aus cam_cron.php im Minutentakt aufgerufen. Nur so bekommt Loxone mit,
 * dass die Kamera seit einer Stunde schweigt (ALTER waechst), ohne dass der
 * Miniserver dafuer jede Minute nachfragen muss.
 *
 * Der Vergleich ist feldweise: der Zaehler BILDER aendert sich bei jeder
 * Aufnahme und gehoert gesendet, PUSH und OK dagegen stehen tagelang gleich -
 * die wuerden den Broker sonst hundertmal am Tag mit demselben Wert belegen.
 */
/**
 * Einen Wert fuer den UDP-Eingang des MQTT-Gateways unschaedlich machen.
 *
 * Das Gateway liest ZEILENWEISE. Ein Zeilenumbruch im Wert - aus einer
 * Fehlermeldung des Betriebssystems, einem Geraetenamen oder der Ausgabe
 * eines Systembefehls - zerlegt die Uebertragung, und aus den Bruchstuecken
 * bildet das Gateway erfundene Themen. Ein Tabulator schadet ebenso, weil
 * Leerzeichen Thema und Wert trennt.
 */
function cam_mqtt_wert_saeubern($v)
{
    $wert = str_replace(array("\r\n", "\r", "\n", "\t"), ' ', (string) $v);
    return trim(preg_replace('/ {2,}/', ' ', $wert));
}

function cam_mqtt_zustand($erzwingen = false)
{
    $cfg = cam_config();
    if (empty($cfg['mqtt_enabled'])) { return 0; }
    $werte = cam_werte();
    /* Felder, die der Empfaenger selbst ausrechnet, gehen nicht ueber MQTT -
       siehe die sechste Spalte in cam_felder(). */
    foreach (cam_felder() as $ac_n => $ac_d) {
        if (empty($ac_d[5]) && array_key_exists($ac_n, $werte)) {
            unset($werte[$ac_n]);
        }
    }
    /* Zusatzwerte je Kamera, die nicht in der Statuszeile stehen (seit 1.9.32:
       zeit_unix<n>, retained, -1 ohne Bild) - im vollen Satz und bei
       Aenderung, also sofort nach jeder Aufnahme. */
    foreach (cam_kameras() as $ac_zk) {
        foreach (cam_mqtt_zustand_zusatz($ac_zk) as $ac_zn => $ac_zw) {
            $werte[$ac_zn . cam_sx($ac_zk)] = $ac_zw;
        }
    }
    $merker = cam_paths()['tmp'] . '/mqtt_letzte.json';
    $vorher = cam_json_lesen($merker);
    $praefix = cam_mqtt_praefix($cfg);
    /* Eine AUSGETRAGENE Kamera (M4, ACTiKamera-a2): stand ihr Platz im
       Kameramerker (bzw. ohne ihn ihr Feld im letzten gesendeten Satz) und ist
       sie jetzt nicht mehr eingerichtet, gehen ihre zurueckbehaltenen Themen
       EINMAL mit ihrem Fehlwert retained hinaus - seit 1.9.32 -1 fuer Zahlen,
       "-" fuer Texte (cam_mqtt_strich_werte(), E-E9). Bis 1.9.22 blieben BILDER2,
       PERSON2, letztes_bild2 ... fuer immer im Broker stehen (gemessen, Fall
       F7); 1.9.23 bis 1.9.25 leerten sie, erkannten die Kamera aber nur am
       /tmp-Merker - ein Neustart zwischen Austragen und Takt liess sie aus.
       Der Kameramerker liegt im Archivordner und uebersteht Neustart und
       Update; ein Platz verlaesst ihn erst, wenn das Senden gelang. */
    $ac_jetzt_k = cam_kameras();
    $ac_gemerkt = cam_mqtt_kameras_gemerkt($praefix);
    $ac_offen = array();
    $ac_weg = 0;
    for ($ac_i = 2; $ac_i <= CAM_MAX; $ac_i++) {
        if (in_array($ac_i, $ac_jetzt_k, true)) {
            continue;
        }
        $ac_war = ($ac_gemerkt !== null) ? in_array($ac_i, $ac_gemerkt, true)
                                         : array_key_exists('OK' . $ac_i, $vorher);
        if (!$ac_war) {
            continue;
        }
        $ac_strich = cam_mqtt_strich_werte($ac_i);
        $ac_n = cam_mqtt($ac_strich);
        if ($ac_n > 0) {
            $ac_weg++;
            cam_log('MQTT: Kameraplatz ' . $ac_i . ' ist ausgetragen - seine ' . count($ac_strich)
                . ' zurueckbehaltenen Themen unter ' . $praefix . '/ gehen einmal mit Fehlwert (-1 bzw. "-") hinaus: '
                . implode(' ', array_keys($ac_strich)));
        } else {
            $ac_offen[] = $ac_i;
            cam_log_selten('ausgetragen_' . $ac_i, 'MQTT: Kameraplatz ' . $ac_i . ' ist ausgetragen, '
                . 'seine Themen liessen sich noch nicht mit Fehlwert senden - der naechste Takt versucht es wieder.');
        }
    }
    $ac_soll_k = array_values(array_unique(array_merge($ac_jetzt_k, $ac_offen)));
    if ($ac_gemerkt === null || $ac_weg > 0) {
        cam_mqtt_kameras_merken($praefix, $ac_soll_k);
    }
    /* Der VOLLE Satz geht hinaus, wenn der Merker eine andere Form traegt
       (Vorfassung, anderes Praefix, geaenderte Retain-Tabelle) und
       spaetestens alle CAM_MQTT_VOLL_S Sekunden (Regeln/07, Abschnitt 2:
       "Vollen Satz alle 30 Minuten; er muss bleiben"). Bis 1.9.21 ging
       nur, was sich geaendert hatte - ein fluechtiges Thema, das sich nie
       aendert, kaeme nach einem Neustart von Broker oder Miniserver nie
       wieder (Faelle R9, R10, R12). */
    $form = cam_mqtt_form($praefix, array_keys($werte));
    $jetzt = time();
    $voll_alt = (isset($vorher['_voll']) && preg_match('/^[0-9]{1,12}\z/', (string) $vorher['_voll']))
        ? (int) $vorher['_voll'] : -1;
    $voll = $erzwingen
        || !isset($vorher['_form']) || (string) $vorher['_form'] !== $form
        || $voll_alt < 0 || ($jetzt - $voll_alt) >= CAM_MQTT_VOLL_S || ($jetzt - $voll_alt) < -300;
    $neu = array();
    foreach ($werte as $k => $v) {
        if ($voll || !array_key_exists($k, $vorher) || (string) $vorher[$k] !== (string) $v) { $neu[$k] = $v; }
    }
    /* Altwerte aus 1.9.19 bis 1.9.21: leeres retain UNMITTELBAR vor dem
       gueltigen Wert, deshalb geht jedes abzuraeumende Thema in diesem
       Lauf mit seinem Wert hinaus, auch unveraendert (Fall R5). */
    $leeren = array();
    $ac_alt = cam_mqtt_altlast($praefix);
    foreach ($ac_alt['themen'] as $ac_t) {
        if (array_key_exists($ac_t, $werte)) {
            $leeren[] = $ac_t;
            $neu[$ac_t] = $werte[$ac_t];
        }
    }
    if (!$neu) { return 0; }
    /* Der Merker wird nur fortgeschrieben, wenn wirklich etwas hinausging.
       Bis 1.9.7 stand er unbedingt da - ein Lauf ohne Broker, ohne UDP-Port
       oder ohne Netzverbindung galt danach als erledigt, und die Werte kamen
       erst bei der naechsten Aenderung wieder. */
    if (cam_mqtt($neu, $leeren) < 1) {
        return 0;
    }
    $ablage = $werte;
    $ablage['_form'] = $form;
    $ablage['_voll'] = $voll ? $jetzt : $voll_alt;
    $js = json_encode($ablage);
    if ($js !== false) { @file_put_contents($merker, $js, LOCK_EX); }
    // Der Satz ging hinaus: diese Plaetze stehen jetzt im Broker (a2).
    cam_mqtt_kameras_merken($praefix, $ac_soll_k);
    return count($neu);
}

/* ==================================================================
 * Loxone-Vorlage (XML-Export)
 *
 * Geprueefter PHP-Nachbau des LoxoneTemplateBuilder - Attributreihenfolge,
 * CRLF und der Tabulator vor den Kindelementen entsprechen dem Original.
 * Uebernommen aus LoxBerry-Plugin-APC-UPS, nur das Kuerzel getauscht.
 * ================================================================== */

function cam_x($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function cam_xml_virtual_in_http($kopf, $cmds)
{
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualInHttp ';
    // HintText steht VORN - so kommen die Ausfuhren aus Loxone Config.
    $o .= 'HintText="" ';
    $o .= 'Title="' . cam_x($kopf['title']) . '" ';
    $o .= 'Comment="' . cam_x(isset($kopf['comment']) ? $kopf['comment'] : '') . '" ';
    $o .= 'Address="' . cam_x(isset($kopf['address']) ? $kopf['address'] : '') . '" ';
    $o .= 'PollingTime="' . cam_x(isset($kopf['polling']) ? $kopf['polling'] : '60') . '"';
    $o .= '>' . $crlf;
    // templateType: 1 = UDP-Eingang, 2 = HTTP-Eingang, 3 = Ausgang.
    $o .= "\t" . '<Info templateType="2" minVersion="17010727"/>' . $crlf;
    foreach ($cmds as $c) {
        $o .= "\t" . '<VirtualInHttpCmd ';
        $o .= 'Title="' . cam_x($c['title']) . '" ';
        $o .= 'Comment="' . cam_x($c['comment']) . '" ';
        $o .= 'Check="' . cam_x($c['check']) . '" ';
        $o .= 'Signed="' . ($c['min'] < 0 ? 'true' : 'false') . '" ';
        $o .= 'Analog="' . (!empty($c['analog']) ? 'true' : 'false') . '" ';
        $o .= 'SourceValLow="0" ';
        $o .= 'DestValLow="0" ';
        $o .= 'SourceValHigh="1" ';
        $o .= 'DestValHigh="1" ';
        $o .= 'DefVal="0" ';
        $o .= 'MinVal="' . (int) $c['min'] . '" ';
        $o .= 'MaxVal="' . (int) $c['max'] . '" ';
        // Ohne Unit steht am virtuellen Eingang eine nackte Zahl.
        $o .= 'Unit="' . cam_x(isset($c['unit']) ? $c['unit'] : '') . '" ';
        $o .= 'HintText="' . cam_x(isset($c['hint']) ? $c['hint'] : '') . '"';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualInHttp>' . $crlf;
    return $o;
}

/**
 * Die zweite Bauform: Loxone sendet Befehle.
 *
 * Ein Schnappschuss hat kein "Aus" - die Ausbefehle bleiben deshalb leer.
 * Leer heisst hier wirklich leer und nicht "fehlt": so kommen die Ausfuhren
 * aus Loxone Config.
 */
function cam_xml_virtual_out($kopf, $cmds)
{
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualOut ';
    $o .= 'HintText="" ';
    $o .= 'Title="' . cam_x($kopf['title']) . '" ';
    $o .= 'Comment="' . cam_x(isset($kopf['comment']) ? $kopf['comment'] : '') . '" ';
    $o .= 'Address="' . cam_x(isset($kopf['address']) ? $kopf['address'] : '') . '" ';
    $o .= 'CmdInit="" ';
    $o .= 'CloseAfterSend="true" ';
    $o .= 'CmdSep=""';
    $o .= '>' . $crlf;
    $o .= "\t" . '<Info templateType="3" minVersion="17010727"/>' . $crlf;
    foreach ($cmds as $c) {
        $o .= "\t" . '<VirtualOutCmd ';
        $o .= 'Title="' . cam_x($c['title']) . '" ';
        $o .= 'Comment="' . cam_x($c['comment']) . '" ';
        $o .= 'CmdOnMethod="GET" ';
        $o .= 'CmdOffMethod="" ';
        $o .= 'CmdOn="' . cam_x($c['on']) . '" ';
        $o .= 'CmdOnHTTP="" ';
        $o .= 'CmdOnPost="" ';
        $o .= 'CmdOff="" ';
        $o .= 'CmdOffHTTP="" ';
        $o .= 'CmdOffPost="" ';
        $o .= 'CmdAnswer="" ';
        $o .= 'Analog="false" ';
        $o .= 'Repeat="0" ';
        $o .= 'RepeatRate="0" ';
        $o .= 'HintText="' . cam_x(isset($c['hint']) ? $c['hint'] : '') . '"';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualOut>' . $crlf;
    return $o;
}

/**
 * Kommentar eines Bausteins: hoechstens 40 Zeichen (U13). Der Kameraname
 * ([Name]) kommt nur dazu, wenn er noch hineinpasst - der Titel traegt die
 * Kennziffer ohnehin, und der HintText nennt den Namen.
 */
function cam_kommentar($kurz, $zusatz)
{
    $n = preg_match_all('/./us', (string) $kurz . (string) $zusatz);
    return ($zusatz !== '' && $n !== false && $n <= 40) ? $kurz . $zusatz : (string) $kurz;
}

/**
 * Kopf einer Importvorlage: Titel, Adresse, Abfragezyklus. EINE Quelle fuer
 * die beiden Importdateien und die Baustein-Liste im Reiter "Einbindung in
 * Loxone" (X-8, 02.10.2026) - bis 1.9.27 standen Titel und Adresse nur als
 * Literal in cam_vorlage()/cam_vorlage_ausgang().
 * $art: 'ein' = virtueller HTTP-Eingang, 'aus' = virtueller Ausgang.
 */
function cam_vorlage_kopf($art, $host = '')
{
    if ($host === '') { $host = gethostname() ?: 'loxberry'; }
    if ($art === 'aus') {
        return array('title' => 'ACTi Kamera senden', 'address' => 'http://' . $host);
    }
    $plugindir = cam_paths()['ordner'];
    return array(
        'title'   => 'ACTi Kamera',
        'address' => 'http://' . $host . '/plugins/' . $plugindir . '/cam.php',
        'polling' => '60',
    );
}

/**
 * Die Befehle des virtuellen HTTP-Eingangs - EINE Quelle fuer die
 * Importdatei und die Baustein-Liste (X-8, 02.10.2026), wie
 * cam_ausgangsbefehle() fuer den Ausgang. 'feld' und 'kamera' liest nur die
 * Liste; die Vorlage schreibt sie nicht.
 */
function cam_eingangsbefehle()
{
    $cmds = array();
    foreach (cam_felder() as $name => $d) {
        list($analog, $min, $max, $schluessel) = $d;
        $ac_kid = isset($d[6]) ? (int) $d[6] : 1;
        $ac_zusatz = (count(cam_kameras()) > 1 && $ac_kid >= 1)
            ? ' [' . cam_kname($ac_kid) . ']' : '';
        /* U13 (Fehlerklasse 9): der Kommentar ist die Kurzform mit hoechstens
           40 Zeichen, die volle Erklaerung samt Kameraname steht im
           HintText. Bis 1.9.22 waren mit zwei Kameras 16 von 23 Kommentaren
           laenger (bis 85), der HintText war ueberall leer. */
        $ac_lang = trim(strip_tags(html_entity_decode(cam_t($schluessel), ENT_QUOTES, 'UTF-8')));
        $ac_kurz = trim(strip_tags(html_entity_decode(cam_t('FELD.K_' . substr($schluessel, 5)), ENT_QUOTES, 'UTF-8')));
        $cmds[] = array(
            'title'   => 'ACTI_' . $name,
            'comment' => cam_kommentar($ac_kurz, $ac_zusatz),
            'hint'    => $ac_lang . $ac_zusatz,
            'check'   => '\i;' . $name . '=\i\v',
            'analog'  => $analog, 'min' => $min, 'max' => $max,
            'unit'    => isset($d[4]) ? (string) $d[4] : '',
            'feld'    => $name,
            'kamera'  => $ac_kid,
        );
    }
    return $cmds;
}

/** array(Dateiname, Inhalt) der Importdatei fuer Loxone Config. */
function cam_vorlage($host = '')
{
    return array('VI_actikamera.xml', cam_xml_virtual_in_http(cam_vorlage_kopf('ein', $host) + array(
        /* Seit 1.9.30 (Welle Bild 20 E13): aus der Sprachdatei, ohne Erzeugungsdatum - so steht er im
           Musterprojekt. Der Titel bleibt fest deutsch (Sprachregel 13.10.2026), nur der Kommentar folgt der
           Sprache der Oberflaeche. */
        'comment' => trim(strip_tags(html_entity_decode(cam_t('LOX.VI_KOMMENTAR'), ENT_QUOTES, 'UTF-8'))),
    ), cam_eingangsbefehle()));
}


/**
 * array(Dateiname, Inhalt) der Importdatei fuer die virtuellen AUSGAENGE.
 *
 * Bis 1.9.7 musste der Anwender diese vier Adressen abtippen. Seit sie das
 * Aktionstoken tragen, ist das eine Fehlerquelle mehr - und ein Tippfehler
 * darin faellt nicht auf: ein virtueller Ausgang wertet die Antwort nicht
 * aus, der Ausfall bliebe still.
 */
/**
 * Die Sendebefehle - EINE Quelle fuer die Importdatei UND die Tabelle im
 * Reiter "Einbindung in Loxone".
 *
 * Zwei Stellen, die dieselben Adressen aufzaehlen, laufen frueher oder spaeter
 * auseinander. Bei Adressen mit Token faellt das niemandem auf: ein
 * virtueller Ausgang wertet die Antwort nicht aus, der Ausfall bliebe still.
 *
 * Ein Titel darf kein Gleichheitszeichen tragen - aus "&lp=1" wurde in einer
 * anderen Linie schon einmal der Bausteinname "EVCC_MODUS_LP=1".
 */
function cam_ausgangsbefehle()
{
    $plugindir = cam_paths()['ordner'];
    $cfg = cam_config();
    $tok = (string) $cfg['aktionstoken'];
    $pfad = '/plugins/' . $plugindir . '/cam.php?';
    $anhang = $tok !== '' ? '&token=' . $tok : '';
    $vorlagen = array(
        array('Bild_Klingel',      'LOX.VO_KLINGEL',  'foto=1&anlass=klingel'),
        array('Bild_Tuer',         'LOX.VO_TUER',     'foto=1&anlass=tuer'),
        array('Bild_Bewegung',     'LOX.VO_BEWEGUNG', 'foto=1&anlass=bewegung'),
        array('Bildserie_Klingel', 'LOX.VO_CLIP',     'clip=1&anlass=klingel'),
    );
    $mehrere = count(cam_kameras()) > 1;
    $cmds = array();
    foreach (cam_kameras() as $id) {
        $sx = cam_sx($id);
        // &kamera= nur, wo es wirklich mehr als eine gibt - eine Adresse ohne
        // ueberfluessige Teile ist leichter nachzuvollziehen.
        $kam = $id > 1 ? '&kamera=' . $id : '';
        foreach ($vorlagen as $v) {
            $cmds[] = array(
                'title'   => 'ACTI_' . $v[0] . $sx,
                'comment' => cam_kommentar(cam_t($v[1]), $mehrere ? ' [' . cam_kname($id) . ']' : ''),
                'hint'    => cam_t($v[1]) . ($mehrere ? ' [' . cam_kname($id) . ']' : ''),
                'on'      => $pfad . $v[2] . $kam . $anhang,
                'kamera'  => $id,
                'art'     => $v[0],     // fuer die Baustein-Liste (X-8)
            );
        }
    }
    return $cmds;
}

/**
 * Die Vorlage der virtuellen AUSGAENGE: seit 1.9.32 die Brueckenvorlage
 * (E-E20) - Behaelter "ACTi Kamera senden" an den UDP-Eingang des
 * MQTT-Gateways (/dev/udp/<LoxBerry>/<Udpinport>), je Kamera dieselben vier
 * Befehle wie bisher, jetzt "publish <praefix>/befehl/foto klingel" usw.
 * (cam_bruecke_vorlagenbefehle()). Kein Token mehr in der Projektdatei; es
 * wirkt nur mit dem Haken "Befehle ueber MQTT annehmen". Der Dateiname
 * VQ_actikamera.xml bleibt (Name im Repo des Musterprojekts); die HTTP-Vorlage
 * mit Aktionstoken heisst jetzt VQ_actikamera_HTTP.xml
 * (cam_vorlage_ausgang_http(), "Bestehende Anlagen").
 */
function cam_vorlage_ausgang($host = '')
{
    if ($host === '') { $host = gethostname() ?: 'loxberry'; }
    $port = (int) cam_mqtt_zustand_pruefen()['udpport'];
    if ($port <= 0) { $port = 11884; }
    return array('VQ_actikamera.xml', cam_xml_virtual_out(array(
        'title'   => 'ACTi Kamera senden',
        'address' => '/dev/udp/' . $host . '/' . $port,
        'comment' => trim(strip_tags(html_entity_decode(cam_t('LOX.VQ_KOMMENTAR_MQTT'), ENT_QUOTES, 'UTF-8'))),
    ), cam_bruecke_vorlagenbefehle()));
}

/** array(Dateiname, Inhalt) der HTTP-Ausgangsvorlage mit Aktionstoken (bis 1.9.31 VQ_actikamera.xml). */
function cam_vorlage_ausgang_http($host = '')
{
    return array('VQ_actikamera_HTTP.xml', cam_xml_virtual_out(cam_vorlage_kopf('aus', $host) + array(
        // Seit 1.9.30 (Welle Bild 20 E13): aus der Sprachdatei, ohne Erzeugungsdatum.
        'comment' => trim(strip_tags(html_entity_decode(cam_t('LOX.VQ_KOMMENTAR'), ENT_QUOTES, 'UTF-8'))),
    ), cam_ausgangsbefehle()));
}

/* ==================================================================
 * Selbstpruefung
 *
 * Beantwortet OHNE Loxone: traegt die Einrichtung? Von unten nach oben -
 * der erste Kreuz-Eintrag ist in aller Regel die Ursache.
 * ================================================================== */

/**
 * Wo liegt die Oberflaeche? Installiert stehen html/ und htmlauth/ in
 * GETRENNTEN Baeumen, im entpackten Archiv nebeneinander. Beide Lagen treffen.
 */
function cam_oberflaeche_pfad()
{
    $p = cam_paths();
    $ordner = $p['ordner'];
    $kandidaten = array();
    if ($p['lbhome'] !== '') {
        $kandidaten[] = $p['lbhome'] . '/webfrontend/htmlauth/plugins/' . $ordner . '/index.php';
    }
    $kandidaten[] = dirname(dirname(__DIR__)) . '/htmlauth/index.php';
    $kandidaten[] = dirname(__DIR__) . '/htmlauth/index.php';
    foreach ($kandidaten as $k) {
        if (is_file($k)) {
            return $k;
        }
    }
    return '';
}

/**
 * Zaehlt die drei Stellen gegeneinander, die immer zusammengehoeren:
 * Reiterleiste, Bereiche und Positivliste - und prueft, ob Leiste und
 * Bereiche das sm-active serverseitig setzen.
 *
 * Rueckgabe: array(leiste, bereiche, liste, aktiv_leiste, aktiv_bereiche)
 */
function cam_reiter_pruefen()
{
    $aus = array('leiste' => 0, 'bereiche' => 0, 'liste' => 0,
                 'aktiv_leiste' => 0, 'aktiv_bereiche' => 0, 'gelesen' => false,
                 'n_leiste' => array(), 'n_bereiche' => array(), 'n_liste' => array(),
                 'fehlt' => array());
    $pfad = cam_oberflaeche_pfad();
    if ($pfad === '') {
        return $aus;
    }
    $q = (string) @file_get_contents($pfad);
    if ($q === '') {
        return $aus;
    }
    $aus['gelesen'] = true;
    /* Die NAMEN einsammeln, nicht nur zaehlen. */
    preg_match_all('/data-pane="(tab-[a-z0-9]+)"/', $q, $m1);
    preg_match_all('/id="(tab-[a-z0-9]+)"/', $q, $m2);
    $aus['n_leiste'] = $m1[1];
    $aus['n_bereiche'] = $m2[1];
    $aus['leiste'] = count($m1[1]);
    $aus['bereiche'] = count($m2[1]);
    if (preg_match('/\^tab-\(([a-z0-9|]+)\)/', $q, $m)) {
        foreach (explode('|', $m[1]) as $ac_e) {
            $aus['n_liste'][] = 'tab-' . $ac_e;
        }
        $aus['liste'] = count($aus['n_liste']);
    }
    // Serverseitiges sm-active, je an der Leiste und am Bereich.
    $aus['aktiv_leiste'] = preg_match_all('/class="sm-tab<\?=[^>]*sm-active/', $q);
    $aus['aktiv_bereiche'] = preg_match_all('/class="sm-pane<\?=[^>]*sm-active/', $q);
    /* Die drei Mengen gegeneinander - in BEIDE Richtungen. Nur so faellt
       ein umbenannter Name auf; gleich viele Eintraege sind noch lange
       nicht dieselben. */
    $ac_alle = array_unique(array_merge($aus['n_leiste'], $aus['n_bereiche'], $aus['n_liste']));
    foreach ($ac_alle as $ac_n) {
        $ac_wo = array();
        if (!in_array($ac_n, $aus['n_leiste'], true))   { $ac_wo[] = 'Leiste'; }
        if (!in_array($ac_n, $aus['n_bereiche'], true)) { $ac_wo[] = 'Bereich'; }
        if (!in_array($ac_n, $aus['n_liste'], true))    { $ac_wo[] = 'Positivliste'; }
        if ($ac_wo) {
            $aus['fehlt'][] = $ac_n . ' (' . implode(', ', $ac_wo) . ')';
        }
    }
    return $aus;
}

/**
 * Tragen alle Formulare der Oberflaeche das Merkmal (U10)? Gelesen wird die
 * Oberflaechendatei selbst: jedes <form>...</form> muss ein Feld formtoken mit
 * cam_formtoken() tragen. Rueckgabe array(gelesen, formen, ohne[]).
 */
function cam_formulare_pruefen()
{
    $aus = array('gelesen' => false, 'formen' => 0, 'ohne' => array());
    $pfad = cam_oberflaeche_pfad();
    $q = ($pfad !== '') ? (string) @file_get_contents($pfad) : '';
    if ($q === '') {
        return $aus;
    }
    $aus['gelesen'] = true;
    preg_match_all('#<form\b(?![^>]*method="get")[^>]*>(.*?)</form>#s', $q, $m);     // ein Filter per GET aendert nichts
    foreach ($m[1] as $i => $inhalt) {
        $aus['formen']++;
        if (strpos($inhalt, 'name="formtoken"') === false || strpos($inhalt, 'cam_formtoken()') === false) {
            $name = 'Formular ' . ($i + 1);
            if (preg_match_all('/name="([A-Za-z_]+)"/', $inhalt, $nn)) {
                foreach ($nn[1] as $n) {
                    if ($n !== 'formtoken' && $n !== 'activetab') { $name = $n; break; }
                }
            }
            $aus['ohne'][] = $name;
        }
    }
    return $aus;
}

/**
 * Antwortet der eigene Endpunkt (U10)? Ein echter Abruf der Statuszeile auf
 * 127.0.0.1 unter dem Port dieser Seite, 3 s Frist. Drei Ausgaenge:
 * 1 Statuszeile kam, 0 eine andere Antwort (HTTP 500, 404, Fremdtext),
 * -1 nicht feststellbar (Archivmodus oder keine Verbindung).
 * Seit 1.9.32: bei endpunkt_ein = 0 ist die gewollte Antwort 403 mit
 * "ACTI;OK=0;ERR=ENDPUNKT_AUS" - auch sie heisst "der Endpunkt antwortet".
 * Rueckgabe array(stand, url, code, auszug).
 */
function cam_endpunkt_pruefen()
{
    $p = cam_paths();
    if ($p['lbhome'] === '') {
        return array(-1, '', 0, '');
    }
    $port = cam_webport();
    $url = 'http://127.0.0.1' . ($port !== 80 ? ':' . $port : '') . '/plugins/' . rawurlencode($p['ordner']) . '/cam.php';
    $ctx = stream_context_create(array('http' => array('timeout' => 3, 'ignore_errors' => true,
        'follow_location' => 0, 'max_redirects' => 1, 'user_agent' => 'LoxBerry ACTi-Plugin Selbsttest')));
    $r = cam_http_abruf($url, $ctx);
    if ((int) $r[1] === 0) {
        return array(-1, $url, 0, '');
    }
    if ((int) $r[1] === 200 && strpos((string) $r[0], 'ACTI;') === 0) {
        return array(1, $url, 200, '');
    }
    if ((int) $r[1] === 403 && !cam_endpunkt_ein(cam_config())
        && strpos((string) $r[0], 'ACTI;OK=0;ERR=ENDPUNKT_AUS') === 0) {
        return array(1, $url, 403, '');
    }
    $auszug = trim(preg_replace('/\s+/', ' ', strip_tags((string) $r[0])));
    return array(0, $url, (int) $r[1], substr($auszug, 0, 80));
}

function cam_pruefungen($offen = false)
{
    $cfg = cam_config();
    $p = cam_paths();
    $z = array();
    $zeile = function ($stand, $frage, $antwort) use (&$z) {
        $z[] = array((int) $stand, $frage, $antwort);
    };

    /* Kamera erreichbar? */
    $ac_adressen = array();
    foreach (cam_kameras() as $ac_kid) {
        $ac_kc = cam_kcfg($ac_kid);
        if (trim((string) $ac_kc['host']) !== '') {
            $ac_adressen[] = cam_kname($ac_kid) . ': ' . $ac_kc['host'];
        }
    }
    $host = trim((string) $cfg['host']);
    $zeile($ac_adressen ? 1 : 0, cam_t('TEST.F_HOST'),
        $ac_adressen ? cam_e(implode(' | ', $ac_adressen)) : cam_t('TEST.A_HOST_FEHLT'));

    /* Zugangsdaten - Form beurteilen, Wert nie zeigen, und JE KAMERA.
       Bis 1.9.16 beurteilte diese Zeile nur Kamera 1: bei vier Kameras
       stand ein Haken da, auch wenn drei davon kein Kennwort hatten -
       eine wahre Aussage ueber ein Viertel der Anlage. Dieselbe Datei
       begruendet 30 Zeilen weiter unten selbst, warum das nicht geht. */
    foreach (cam_kameras() as $ac_kid) {
        $ac_kc = cam_kcfg($ac_kid);
        $ac_wer = count(cam_kameras()) > 1 ? ' (' . cam_e(cam_kname($ac_kid)) . ')' : '';
        if ($ac_kc['user'] === '' && $ac_kc['pass'] === '') {
            $zeile(-1, cam_t('TEST.F_ZUGANG') . $ac_wer, cam_t('TEST.A_ZUGANG_KEINE'));
        } elseif ($ac_kc['pass'] !== '' && $ac_kc['user'] === '') {
            $zeile(0, cam_t('TEST.F_ZUGANG') . $ac_wer, cam_t('TEST.A_ZUGANG_PW_OHNE_USER'));
        } else {
            $zeile(1, cam_t('TEST.F_ZUGANG') . $ac_wer,
                sprintf(cam_t('TEST.A_ZUGANG_OK'), cam_e($ac_kc['user']), strlen($ac_kc['pass'])));
        }
    }

    /* Rechte der Konfiguration */
    if (is_file($p['config'])) {
        $rechte = substr(sprintf('%o', fileperms($p['config'])), -3);
        $zeile($rechte === '600' ? 1 : 0, cam_t('TEST.F_RECHTE'),
            sprintf(cam_t($rechte === '600' ? 'TEST.A_RECHTE_OK' : 'TEST.A_RECHTE_OFFEN'), $rechte));
    }

    /* Anmeldeart - ebenfalls je Kamera, sie ist je Kamera einstellbar. */
    foreach (cam_kameras() as $ac_kid) {
        $ac_kc = cam_kcfg($ac_kid);
        $ac_wer = count(cam_kameras()) > 1 ? ' (' . cam_e(cam_kname($ac_kid)) . ')' : '';
        if ($ac_kc['auth'] === 'digest' && !function_exists('curl_init')) {
            $t = cam_digest_selbsttest();
            $zeile($t[0] ? 1 : 0, cam_t('TEST.F_DIGEST') . $ac_wer,
                cam_t($t[0] ? 'TEST.A_DIGEST_OK' : 'TEST.A_DIGEST_FEHL'));
        } else {
            $zeile(1, cam_t('TEST.F_AUTH') . $ac_wer,
                sprintf(cam_t('TEST.A_AUTH'), cam_e($ac_kc['auth']),
                    function_exists('curl_init') ? 'cURL' : cam_t('TEST.A_AUTH_STREAM')));
        }
    }

    /* Der Zustand wird EINMAL geholt und von hier ab benutzt. Vorher stand
       die Zuweisung weiter unten, und die Zeile zum Minutentakt las eine noch
       nicht gesetzte Variable - sie war deshalb immer gruen. */
    $st = cam_state();

    /* Antwortet JEDE Kamera?
       Die Ursache gehoert vor die Wirkung: wer hier ein Kreuz sieht, braucht
       die Zeilen darunter ueber Bilder und Archiv gar nicht mehr zu deuten.
       Und je Kamera eine eigene Zeile - eine gemeinsame waere bei zwei
       Kameras eine wahre Aussage ueber die halbe Anlage. */
    $ac_mehrere = count(cam_kameras()) > 1;
    foreach (cam_kameras() as $ac_kid) {
        $ac_b = cam_betrieb($ac_kid);
        $ac_frage = cam_t('TEST.F_ERREICHBAR')
            . ($ac_mehrere ? ' (' . cam_e(cam_kname($ac_kid)) . ')' : '');
        $ac_kc = cam_kcfg($ac_kid);
        if (trim((string) $ac_kc['host']) === '') {
            $zeile(-1, $ac_frage, cam_t('TEST.A_HOST_FEHLT'));
        } elseif ((int) $cfg['pruef_minuten'] <= 0) {
            $zeile(-1, $ac_frage, cam_t('TEST.A_ERREICHBAR_AUS'));
        } elseif ((int) $ac_b['erreichbar'] === -1) {
            $zeile(-1, $ac_frage, cam_t('TEST.A_ERREICHBAR_NIE'));
        } elseif (cam_erreichbar_gealtert($ac_b, $cfg['pruef_minuten'])[1]) {
            // C7: dieselbe Altersgrenze wie am Endpunkt.
            $zeile(0, $ac_frage,
                sprintf(cam_t('TEST.A_ERREICHBAR_ALT'), cam_e((string) $ac_b['geprueft']),
                        3 * (int) $cfg['pruef_minuten']));
        } elseif ((int) $ac_b['erreichbar'] === 1) {
            $zeile(1, $ac_frage,
                sprintf(cam_t('TEST.A_ERREICHBAR_JA'), cam_e((string) $ac_b['geprueft'])));
        } else {
            $zeile(0, $ac_frage,
                sprintf(cam_t('TEST.A_ERREICHBAR_NEIN'), (int) $ac_b['fehler'],
                        cam_e((string) $ac_b['grund'])));
        }
    }

    /* Laeuft der Minutentakt? Ohne ihn gibt es weder Zeitraffer noch
       Bereinigung noch MQTT - und keine der Zeilen darunter ist noch aktuell. */
    $ac_hm = (int) $st['herz_min'];
    if ($ac_hm < 0) {
        $zeile(0, cam_t('TEST.F_HERZ'), cam_t('TEST.A_HERZ_NIE'));
    } else {
        $zeile($ac_hm <= 5 ? 1 : 0, cam_t('TEST.F_HERZ'),
            sprintf(cam_t($ac_hm <= 5 ? 'TEST.A_HERZ_OK' : 'TEST.A_HERZ_ALT'), $ac_hm));
    }

    /* Letztes Bild - je Kamera. */
    foreach (cam_kameras() as $ac_kid) {
        $ac_ks = ($ac_kid === 1) ? $st : cam_state($ac_kid);
        $ac_frage = cam_t('TEST.F_BILD')
            . ($ac_mehrere ? ' (' . cam_e(cam_kname($ac_kid)) . ')' : '');
        if ((int) $ac_ks['alter_min'] < 0) {
            $zeile(0, $ac_frage, cam_t('TEST.A_BILD_KEINS'));
        } else {
            $frisch = (int) $ac_ks['alter_min'] <= 1440;
            $zeile($frisch ? 1 : -1, $ac_frage,
                sprintf(cam_t('TEST.A_BILD_OK'), (int) $ac_ks['alter_min'],
                        cam_e($ac_ks['letzter_anlass'])));
        }
    }

    /* Speicherbestand.
       Diese Zeile urteilt nicht, sie zaehlt - und bei einer leeren Menge sagt
       sie das auch. Ein Haken auf "0 Bilder, 0 Serien, 0 Zeitrafferbilder"
       beruhigt an genau der Stelle, an der jemand hinsieht, weil nichts
       ankommt. */
    $ac_sum = array('bilder' => 0, 'clips' => 0, 'timelapse' => 0);
    foreach (cam_kameras() as $ac_kid) {
        $ac_ks = $ac_kid === 1 ? $st : cam_state($ac_kid);
        foreach ($ac_sum as $ac_k => $ac_n) { $ac_sum[$ac_k] = $ac_n + (int) $ac_ks[$ac_k]; }
    }
    $ac_ges = array_sum($ac_sum);
    $zeile($ac_ges > 0 ? 1 : -1, cam_t('TEST.F_ARCHIV'),
        $ac_ges > 0
            ? sprintf(cam_t('TEST.A_ARCHIV'), $ac_sum['bilder'], $ac_sum['clips'], $ac_sum['timelapse'], (int) $cfg['keep_days'])
            : cam_t('TEST.A_ARCHIV_LEER'));
    list($ac_mg, $ac_ms) = cam_medien_pruefen();
    $zeile($ac_ms ? 0 : ($ac_mg > 0 ? 1 : -1), cam_t('TEST.F_MEDIEN'),
        $ac_ms ? sprintf(cam_t('TEST.A_MEDIEN_FEHL'), cam_e(implode(', ', $ac_ms))) : ($ac_mg > 0 ? sprintf(cam_t('TEST.A_MEDIEN_OK'), $ac_mg) : cam_t('TEST.A_ARCHIV_LEER')));

    /* Zeitraffer und Bereinigung - laufen sie? */
    foreach (cam_kameras() as $ac_kid) {
        $ac_frage = cam_t('TEST.F_TIMELAPSE') . ($ac_mehrere ? ' (' . cam_e(cam_kname($ac_kid)) . ')' : '');
        $ac_tb = glob(cam_ordner($ac_kid, 'timelapse') . '/????-??-??.jpg') ?: array();
        $ac_tl = $ac_tb ? basename(end($ac_tb), '.jpg') : '';
        list($ac_tn) = cam_zeitraffer_versuche($ac_kid, date('Y-m-d'));
        if (empty($cfg['timelapse'])) {
            $zeile(-1, $ac_frage, cam_t('TEST.A_TIMELAPSE_AUS'));
        } elseif ($ac_tn > 0 && $ac_tl !== date('Y-m-d')) {
            $zeile(0, $ac_frage, sprintf(cam_t('TEST.A_TIMELAPSE_FEHLT'), $ac_tn, $ac_tl !== '' ? cam_e($ac_tl) : '–'));
        } elseif ($ac_tl === '') {
            $zeile(-1, $ac_frage, cam_t('TEST.A_TIMELAPSE_NIE'));
        } else {
            $zeile($ac_tl >= date('Y-m-d', strtotime('yesterday')) ? 1 : -1, $ac_frage, sprintf(cam_t('TEST.A_TIMELAPSE_OK'), cam_e($ac_tl)));
        }
    }
    $ac_cf = $p['tmp'] . '/cleanup_am.txt';
    $ac_cl = is_file($ac_cf) ? trim((string) @file_get_contents($ac_cf)) : '';
    $zeile($ac_cl !== '' ? 1 : -1, cam_t('TEST.F_CLEANUP'), $ac_cl !== '' ? sprintf(cam_t('TEST.A_CLEANUP_OK'), cam_e($ac_cl)) : cam_t('TEST.A_CLEANUP_NIE'));

    /* ffmpeg - fuer Clips und Zeitraffer-Video */
    $ff = cam_ffmpeg();
    $zeile($ff !== '' ? 1 : -1, cam_t('TEST.F_FFMPEG'),
        $ff !== '' ? cam_e($ff) : cam_t('TEST.A_FFMPEG_FEHLT'));

    /* RTSP erreichbar? (ACTiKamera-b1) - je Kamera, aus der letzten Messung
       ueber den Knopf "RTSP-Weg pruefen". Gemessen wird NUR auf den Knopf
       (bis zu 8 s je Kamera); ein Seitenaufbau startet kein ffmpeg. Ein Haken
       nur fuer eine Messung, die hoechstens CAM_RTSP_AKTUELL_S alt ist -
       sonst "i" mit dem alten Ergebnis (Fehlerklasse 8: kein Haken fuer etwas
       nicht Gemessenes). */
    $ac_rp = cam_rtsp_pruefung_lesen();
    foreach (cam_kameras() as $ac_kid) {
        $ac_frage = cam_t('TEST.F_RTSP') . ($ac_mehrere ? ' (' . cam_e(cam_kname($ac_kid)) . ')' : '');
        $ac_r = isset($ac_rp[$ac_kid]) ? $ac_rp[$ac_kid] : null;
        $ac_ts = $ac_r !== null ? strtotime((string) $ac_r['zeit']) : false;
        if ($ff === '') {
            $zeile(-1, $ac_frage, cam_t('TEST.A_RTSP_OHNE_FFMPEG'));
        } elseif ($ac_r === null || $ac_ts === false) {
            $zeile(-1, $ac_frage, cam_t('TEST.A_RTSP_NIE'));
        } elseif ((int) $ac_r['stand'] === -1) {
            $zeile(-1, $ac_frage, sprintf(cam_t('TEST.A_RTSP_NICHT'), cam_e((string) $ac_r['grund'])));
        } elseif (abs(time() - $ac_ts) > CAM_RTSP_AKTUELL_S) {
            $zeile(-1, $ac_frage, sprintf(cam_t('TEST.A_RTSP_ALT'), cam_e(date('d.m.Y H:i', $ac_ts)),
                cam_t((int) $ac_r['stand'] === 1 ? 'TEST.A_RTSP_ALT_JA' : 'TEST.A_RTSP_ALT_NEIN')));
        } elseif ((int) $ac_r['stand'] === 1) {
            $zeile(1, $ac_frage, sprintf(cam_t('TEST.A_RTSP_JA'), cam_e(date('d.m.Y H:i:s', $ac_ts)),
                (int) $ac_r['dauer_ms'], cam_e((string) $ac_r['adresse'])));
        } else {
            $zeile(0, $ac_frage, sprintf(cam_t('TEST.A_RTSP_NEIN'), cam_e(date('d.m.Y H:i:s', $ac_ts)),
                cam_e((string) $ac_r['grund']), cam_e((string) $ac_r['adresse'])));
        }
    }

    /* MQTT */
    $m = cam_mqtt_zustand_pruefen();
    if (empty($cfg['mqtt_enabled'])) {
        $zeile(-1, cam_t('TEST.F_MQTT'), cam_t('TEST.A_MQTT_AUS'));
    } elseif (!$m['gefunden']) {
        $zeile(0, cam_t('TEST.F_MQTT'), cam_t('TEST.A_MQTT_KEIN_ABSCHNITT'));
    } elseif (!$m['udpport']) {
        $zeile(0, cam_t('TEST.F_MQTT'), cam_t('TEST.A_MQTT_KEIN_PORT'));
    } elseif (!$m['autostart']) {
        $zeile(0, cam_t('TEST.F_MQTT'), cam_t('TEST.A_MQTT_KEIN_AUTOSTART'));
    } else {
        $zeile(1, cam_t('TEST.F_MQTT'),
            sprintf(cam_t('TEST.A_MQTT_OK'), (int) $m['udpport'], cam_e($cfg['mqtt_topic'])));
    }

    /* Nachtwelle N4 (1.9.34): stehen unter MQTT-Gateway V2 die Haken der Hakenliste (Reiter MQTT) mit dem richtigen
       Noncached? Liest config/system/subscriptions.json; unter V1 und bei ausgeschaltetem MQTT ein Strich. */
    list($ac_v2s, $ac_v2t) = cam_v2_haken_lage($cfg);
    $zeile($ac_v2s === 2 ? -1 : $ac_v2s, cam_t('TEST.F_V2_HAKEN'), cam_e($ac_v2t));

    /* 1.9.48: faellt das Themen-Praefix auf einen gemeinsamen Bereich unter haus/ (Regeln/07)? */
    list($ac_hbs, $ac_hbt) = cam_pruef_praefix_haus($cfg);
    $zeile($ac_hbs, cam_t('HAUSBEREICH.F_TEST'), $ac_hbt);

    /* Steht jedes Thema, das der Quelltext sendet, auch in der Themenliste?
       Die Liste ist die Anleitung; ein Thema, das nur im Code vorkommt, findet
       in Loxone niemand. Gelesen werden die cam_mqtt(array(...))-Aufrufe. */
    $ac_qt = cam_mqtt_quelltext_themen();
    if (!$ac_qt) {
        $zeile(-1, cam_t('TEST.F_THEMEN'), cam_t('TEST.A_THEMEN_UNLESBAR'));
    } else {
        $ac_fehlt = array();
        foreach (array_keys($ac_qt) as $ac_k) {
            if (!cam_mqtt_thema_bekannt($ac_k)) { $ac_fehlt[] = $ac_k; }
        }
        /* Die Gegenrichtung (M6): jedes Thema der Liste muss gesendet werden -
           entweder in einem cam_mqtt(array(...))-Aufruf (Stamm ohne
           Kennziffer) oder als Feld mit "ueber MQTT" = 1 aus cam_felder(),
           das cam_mqtt_zustand() sendet. Bis 1.9.22 blieb die Zeile gruen,
           wenn ein versprochenes Thema aus dem Sendecode fiel (gemessen: zeit
           entfernt, Haken blieb). */
        $ac_felder = cam_felder();
        $ac_nie = array();
        // Seit 1.9.32: was cam_mqtt_zustand() als Zusatzwert mitsendet (zeit_unix), gilt als gesendet.
        $ac_zz = array_keys(cam_mqtt_zustand_zusatz(1));
        foreach (array_keys(cam_mqtt_themenliste()) as $ac_t) {
            $ac_stamm = preg_match('/^(.*?)([2-9])\z/', $ac_t, $ac_mm)
                && (int) $ac_mm[2] <= CAM_MAX && (isset($ac_qt[$ac_mm[1]]) || in_array($ac_mm[1], $ac_zz, true))
                ? $ac_mm[1] : $ac_t;
            $ac_feld = (isset($ac_felder[$ac_t]) && !empty($ac_felder[$ac_t][5])) || in_array($ac_stamm, $ac_zz, true);
            if (!isset($ac_qt[$ac_stamm]) && !$ac_feld) { $ac_nie[] = $ac_t; }
        }
        $ac_antw = array();
        if ($ac_fehlt) {
            $ac_antw[] = sprintf(cam_t('TEST.A_THEMEN_FEHLT'), cam_e(implode(', ', $ac_fehlt)));
        }
        if ($ac_nie) {
            $ac_antw[] = sprintf(cam_t('TEST.A_THEMEN_NIE'), cam_e(implode(', ', $ac_nie)));
        }
        $zeile(($ac_fehlt || $ac_nie) ? 0 : 1, cam_t('TEST.F_THEMEN'),
            $ac_antw
                ? implode(' ', $ac_antw)
                : sprintf(cam_t('TEST.A_THEMEN_OK'), count($ac_qt),
                          count(cam_mqtt_themenliste())));
    }

    /* Befehlsbruecke (seit 1.9.32): aus (Haken), laeuft oder steht. */
    $ac_bl = cam_bruecke_lage();
    $zeile($ac_bl[0] === true ? 1 : ($ac_bl[0] === null ? -1 : 0), cam_t('TEST.F_BRUECKE'), $ac_bl[1]);

    /* HTTP-Lesezweig (seit 1.9.32, E-E12): an heisst bestehende Anlage, aus
       ist gewollt (Werte ueber MQTT) - kein Kreuz. */
    $zeile(cam_endpunkt_ein($cfg) ? 1 : -1, cam_t('TEST.F_LESEZWEIG'),
        cam_t(cam_endpunkt_ein($cfg) ? 'TEST.A_LESEZWEIG_AN' : 'TEST.A_LESEZWEIG_AUS'));

    /* Keine Aussage des Dienstes ueber sich selbst und nichts, was allein
       durch die Uhr falsch wird, geht retained hinaus (Regeln/07,
       Abschnitt 3, Entscheidungen vom 18., 19. und 24.09.2026). Die Zeile
       haelt die Retain-Tabelle gegen diese Liste und nennt jeden Eintrag,
       der zurueckfiele. */
    $ac_zu = array();
    $ac_bf = cam_basisfelder();
    for ($ac_i = 1; $ac_i <= CAM_MAX; $ac_i++) {
        foreach (cam_mqtt_altlast_staemme() as $ac_s) {
            // PTEST gibt es nur einmal (siebte Spalte 0), nicht je Kamera.
            if ($ac_i > 1 && empty($ac_bf[$ac_s][6])) { continue; }
            if (cam_mqtt_retained($ac_s . cam_sx($ac_i))) { $ac_zu[$ac_s . cam_sx($ac_i)] = true; }
        }
    }
    // Das Lebenszeichen (seit 1.9.32 zaehler statt online/ts) geht nie retained.
    foreach (array('zaehler') as $ac_s) {
        if (cam_mqtt_retained($ac_s)) { $ac_zu[$ac_s] = true; }
    }
    $zeile($ac_zu ? 0 : 1, cam_t('TEST.F_DIENSTAUSSAGE'),
        $ac_zu ? sprintf(cam_t('TEST.A_DIENSTAUSSAGE_FEHL'), cam_e(implode(', ', array_keys($ac_zu))))
               : cam_t('TEST.A_DIENSTAUSSAGE_OK'));

    /* Die feste Bildadresse gegen das Stromkennwort. Wer den Kamerastrom mit
       einem Kennwort schuetzt, aber das letzte Bild unter der festen Adresse
       liegen laesst, hat das aktuelle Bild seiner Haustuer offen im Netz -
       Apache liefert die Datei ohne PHP aus, cam.php sieht den Abruf nie.
       Am 06.09.2026 an der Anlage gemessen. */
    $ac_bf = !empty($cfg['bild_fest']);
    $ac_st = trim((string) $cfg['stream_token']) !== '';
    if (!$ac_bf) {
        $zeile(1, cam_t('TEST.F_BILDADRESSE'), cam_t('TEST.A_BILD_ZU'));
    } elseif (!$ac_st) {
        $zeile(-1, cam_t('TEST.F_BILDADRESSE'), cam_t('TEST.A_BILD_OFFEN_OHNE_KENNWORT'));
    } else {
        $zeile(0, cam_t('TEST.F_BILDADRESSE'), cam_t('TEST.A_BILD_OFFEN_TROTZ_KENNWORT'));
    }

    /* Reiterleiste, Bereiche und Positivliste gegeneinander.
       Diese Zeile ersetzt eine Pruefung, die hausstandard_pruefen.py seit dem
       serverseitigen sm-active nicht mehr leisten kann: eine zusammengesetzte
       CSS-Klasse ist statisch nicht mehr zu lesen. Fehlt ein Name in der
       Positivliste, ist der Reiter sichtbar und anklickbar - aber nach jedem
       Absenden springt die Seite zurueck auf Einstellungen. */
    $ac_r = cam_reiter_pruefen();
    if (!$ac_r['gelesen']) {
        $zeile(-1, cam_t('TEST.F_REITER'), cam_t('TEST.A_REITER_UNGELESEN'));
    } else {
        $ac_einig = (!$ac_r['fehlt']
                     && $ac_r['leiste'] === $ac_r['aktiv_leiste']
                     && $ac_r['leiste'] === $ac_r['aktiv_bereiche']
                     && $ac_r['leiste'] > 0);
        $ac_antwort = sprintf(cam_t($ac_einig ? 'TEST.A_REITER_OK' : 'TEST.A_REITER_FEHL'),
            (int) $ac_r['leiste'], (int) $ac_r['bereiche'], (int) $ac_r['liste'],
            (int) $ac_r['aktiv_leiste'], (int) $ac_r['aktiv_bereiche']);
        if ($ac_r['fehlt']) {
            $ac_antwort .= ' ' . sprintf(cam_t('TEST.A_REITER_NAMEN'),
                                         implode('; ', $ac_r['fehlt']));
        }
        $zeile($ac_einig ? 1 : 0, cam_t('TEST.F_REITER'), $ac_antwort);
    }

    /* Drei Pflichtzeilen nach Regeln/04 (U10, Pruefung 29.09.2026). Bis
       1.9.22 fehlten sie; ein Formular ohne Merkmal, ein Endpunkt mit HTTP
       500 und eine aus der Zweitschrift geheilte Konfiguration blieben hier
       unsichtbar (Eichung: Merkmal aus einem Formular genommen, keine Zeile
       wechselte). */
    $ac_fm = cam_formulare_pruefen();
    if (!$ac_fm['gelesen']) {
        $zeile(-1, cam_t('TEST.F_FORMTOKEN'), cam_t('TEST.A_FORMTOKEN_UNGELESEN'));
    } elseif ($ac_fm['ohne'] || $ac_fm['formen'] === 0) {
        $zeile(0, cam_t('TEST.F_FORMTOKEN'), sprintf(cam_t('TEST.A_FORMTOKEN_FEHL'),
            count($ac_fm['ohne']), (int) $ac_fm['formen'], cam_e(implode(', ', $ac_fm['ohne']))));
    } else {
        $zeile(1, cam_t('TEST.F_FORMTOKEN'), sprintf(cam_t('TEST.A_FORMTOKEN_OK'), (int) $ac_fm['formen']));
    }

    $ac_ep = cam_endpunkt_pruefen();
    if ($ac_ep[1] === '') {
        $zeile(-1, cam_t('TEST.F_ENDPUNKT'), cam_t('TEST.A_ENDPUNKT_ARCHIV'));
    } elseif ($ac_ep[0] === 1) {
        $zeile(1, cam_t('TEST.F_ENDPUNKT'), sprintf(cam_t('TEST.A_ENDPUNKT_OK'), cam_e($ac_ep[1])));
    } elseif ($ac_ep[0] === 0) {
        $zeile(0, cam_t('TEST.F_ENDPUNKT'), sprintf(cam_t('TEST.A_ENDPUNKT_FEHL'), cam_e($ac_ep[1]),
            (int) $ac_ep[2], cam_e($ac_ep[3])));
    } else {
        $zeile(-1, cam_t('TEST.F_ENDPUNKT'), sprintf(cam_t('TEST.A_ENDPUNKT_NICHT'), cam_e($ac_ep[1])));
    }

    /* Der Zustand VOR der Heilung: cam_config() haelt ihn in
       konfig_geheilt.txt fest, ein Speichern quittiert ihn. */
    clearstatcache();
    if (is_file(cam_heil_merker())) {
        $zeile(0, cam_t('TEST.F_HEIL'), sprintf(cam_t('TEST.A_HEIL_GEHEILT'),
            cam_e(trim((string) @file_get_contents(cam_heil_merker())))));
    } else {
        $ac_hd = is_file($p['config']) ? json_decode((string) @file_get_contents($p['config']), true) : null;
        if (!is_array($ac_hd)) {
            $zeile(0, cam_t('TEST.F_HEIL'), cam_t('TEST.A_HEIL_KAPUTT'));
        } elseif (!cam_hat_token($ac_hd)) {
            $zeile(0, cam_t('TEST.F_HEIL'), cam_t('TEST.A_HEIL_OHNE_TOKEN'));
        } elseif ($ac_kap = glob($p['config'] . '.kaputt*')) {
            $ac_kn = end($ac_kap);
            $zeile(-1, cam_t('TEST.F_HEIL'), sprintf(cam_t('TEST.A_HEIL_KAPUTT_ALT'),
                cam_e(implode(', ', array_map('basename', $ac_kap))), date('d.m.Y H:i', (int) filemtime($ac_kn))));
        } else {
            $zeile(1, cam_t('TEST.F_HEIL'), cam_t('TEST.A_HEIL_OK'));
        }
    }
    $ac_lb = cam_lade_b();
    $ac_ls = sicherung_lade_saetze($ac_lb, cam_lade_beanstandungen());
    $zeile($ac_ls ? 0 : 1, sicherung_t('K_LADE_FRAGE', $ac_lb), $ac_ls ? implode(' ', $ac_ls) : sicherung_t('K_LADE_KEINE', $ac_lb));
    list($ac_as, $ac_ah) = ansage_pruefzeile(cam_ansage_pruefblock($cfg), $offen, cam_ansage_k());
    $zeile($ac_as, cam_t('TEST.F_ANSAGE'), $ac_ah);
    list($ac_ms, $ac_mt) = meld_pruefzeile(cam_meld_block($cfg), cam_meld_bean($cfg), cam_meld_k());
    $zeile($ac_ms, cam_t('SIGNALMELDUNG.F_TEST'), cam_e($ac_mt));

    /* Vorlage wohlgeformt - gehoert hierher, nicht erst in die Pruefung vor
       dem Ausliefern: eine kaputte Vorlage merkt der Anwender sonst erst in
       Loxone Config, und dort sucht er den Fehler bei sich. */
    /* Beide Bauformen pruefen, nicht nur die eine - seit es eine
       Ausgangsvorlage gibt, waere ein Haken auf die haelfte der Wahrheit. */
    $alt = libxml_use_internal_errors(true);
    $gut = true;
    foreach (array(cam_vorlage(), cam_vorlage_ausgang(), cam_vorlage_ausgang_http()) as $ac_v) {
        if (simplexml_load_string($ac_v[1]) === false) { $gut = false; }
    }
    libxml_clear_errors();
    libxml_use_internal_errors($alt);
    $zeile($gut ? 1 : 0, cam_t('TEST.F_VORLAGE'),
        cam_t($gut ? 'TEST.A_VORLAGE_OK' : 'TEST.A_VORLAGE_KAPUTT'));

    return $z;
}

function cam_e($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** Zustand des MQTT-Gateways von LoxBerry. */
function cam_mqtt_zustand_pruefen()
{
    $p = cam_paths();
    $aus = array('gefunden' => false, 'udpport' => 0, 'autostart' => false,
                 'fassung' => 0);
    if ($p['lbhome'] === '') { return $aus; }
    $f = $p['lbhome'] . '/config/system/general.json';
    if (!is_file($f)) { return $aus; }
    $d = json_decode((string) @file_get_contents($f), true);
    if (!isset($d['Mqtt'])) { return $aus; }
    $aus['gefunden'] = true;
    $aus['udpport'] = isset($d['Mqtt']['Udpinport']) ? (int) $d['Mqtt']['Udpinport'] : 0;
    $aus['autostart'] = gesund_autostart(isset($d['Mqtt']['Gatewayautostart']) ? $d['Mqtt']['Gatewayautostart'] : null);
    /* Die FASSUNG des Gateways, ab Werk 1. Sie entscheidet, was der Anwender
     * eintragen muss: unter V1 jedes Thema von Hand, ab V2 erscheint die
     * Themengruppe von selbst in den Subscriptions. Ohne diese Zeile
     * behauptete die Oberflaeche den V1-Satz unbedingt - fuer jeden
     * V2-Anwender ein Verweis auf einen Eingabeplatz, den es nicht gibt.
     * 0 heisst "nicht feststellbar" und wird als solches angezeigt. */
    $aus['fassung'] = isset($d['Mqtt']['Gatewayversion']) ? (int) $d['Mqtt']['Gatewayversion'] : 0;
    return $aus;
}

/**
 * Rueckgabe: Zahl der wirklich abgesetzten Meldungen (0 = nichts ging hinaus).
 *
 * $leeren: Schluessel, deren zurueckbehaltener Altwert abgeraeumt wird - ein
 * leeres "retain" unmittelbar vor dem gueltigen Wert, in derselben
 * Verbindung (Bauform der Nachlese, berichtigt 25.09.2026).
 */
function cam_mqtt($werte, $leeren = array())
{
    $cfg = cam_config();
    if (empty($cfg['mqtt_enabled'])) {
        return 0;
    }
    $p = cam_paths();
    if ($p['lbhome'] === '') {
        return 0;
    }
    $gen = @json_decode((string) @file_get_contents($p['lbhome'] . '/config/system/general.json'), true);
    $udpport = 0;
    if (isset($gen['Mqtt']['Udpinport'])) {
        $udpport = (int) $gen['Mqtt']['Udpinport'];
    }
    if (!$udpport && isset($gen['mqtt']['udpinport'])) {
        $udpport = (int) $gen['mqtt']['udpinport'];
    }
    if (!$udpport) {
        return 0;
    }
    $prefix = cam_mqtt_praefix($cfg);
    cam_praefix_haus_melden($cfg);   // 1.9.48: Praefix im gemeinsamen Bereich? melden, nicht anhalten
    /* stream_socket_client() statt socket_create(): letzteres steckt in der
       Erweiterung php-sockets, die nicht garantiert geladen ist. Fehlt sie,
       ist das KEIN abfangbarer Fehler, sondern ein fataler - und im Cron, der
       nach /dev/null schreibt, sieht das niemand. stream_socket_client
       gehoert zum Kern und tut dasselbe. */
    $s = @stream_socket_client('udp://127.0.0.1:' . $udpport, $eno, $estr, 2);
    if (!$s) {
        cam_log('MQTT: UDP-Eingang ' . $udpport . ' nicht erreichbar (' . $estr . ')');
        return 0;
    }
    $gesendet = 0;
    $ac_dg = 0;
    $ac_leer = array();
    foreach ((array) $leeren as $ac_t) { $ac_leer[(string) $ac_t] = true; }
    foreach ((array) $werte as $k => $v) {
        if (isset($ac_leer[(string) $k])) {
            /* Ein Leerzeichen hinter dem Thema, sonst keine Nutzlast: die
               Form, die das Gateway als Loeschung liest (Regeln/07,
               Nachtrag 19.09.2026: mqttgateway.pl:281, :311-315, :357). */
            if ($ac_dg++ > 0) { usleep(CAM_MQTT_PAUSE_US); }
            if (@fwrite($s, 'retain ' . $prefix . '/' . $k . ' ') !== false) {
                $gesendet++;
            }
        }
        $wert = cam_mqtt_wert_saeubern($v);
        /* NIE eine leere Nutzlast (M1, Entscheidungen 3 und 5 vom 29.09.2026):
           ein Wert ohne Aussage geht als "-" hinaus. Bis 1.9.22 ging objekte
           nach jeder Aufnahme ohne Treffer - dem Regelfall - leer hinaus, und
           das Gateway reichte den leeren Wert an den Miniserver weiter; ein
           leerer retained Zustand ging als publish, und der Altwert blieb im
           Broker stehen. "retain" und "publish" gehen denselben Weg - das
           Gateway unterscheidet sie am ersten Wort (mqttgateway.pl, sub
           udpin). */
        if ($wert === '') {
            $wert = '-';
        }
        $retain = cam_mqtt_retained($k);
        $msg = ($retain ? 'retain ' : 'publish ') . $prefix . '/' . $k . ' ' . $wert;
        /* 5 ms zwischen zwei Datagrammen (M8, Regeln/07): ein Stoss ohne
           Pause ist am UDP-Eingang des Gateways messbar verlustbehaftet. Bis
           1.9.22 gingen bei vier Kameras 40 Datagramme in einem Stoss. */
        if ($ac_dg++ > 0) { usleep(CAM_MQTT_PAUSE_US); }
        if (@fwrite($s, $msg) !== false) {
            $gesendet++;
        }
    }
    fclose($s);
    return $gesendet;
}

/* ==================================================================
 * Altwerte im Broker, Rueckfrage beim Broker, Deinstallation
 * ================================================================== */

/** Spaetestens nach so vielen Sekunden geht der volle Satz erneut hinaus. */
define('CAM_MQTT_VOLL_S', 1800);

/** Pause zwischen zwei Datagrammen an den UDP-Eingang (M8), Mikrosekunden. */
define('CAM_MQTT_PAUSE_US', 5000);

/**
 * Die Abo-Datei des MQTT-Gateways: config/plugins/<ordner>/mqtt_subscriptions.cfg
 * mit "<praefix>/#" (M7). Das Gateway V1 liest sie selbst und abonniert jede
 * Zeile (Regeln/07, am Geraet belegt). Bis 1.9.22 gab es sie nicht; der
 * Anwender musste acti/# von Hand eintragen und nach jedem Praefixwechsel
 * erneut. Geschrieben wird nur bei eingeschaltetem MQTT und nur, wenn sie
 * fehlt oder abweicht - der Installer raeumt den Konfigordner bei jedem
 * Update ab, der Minutentakt legt sie wieder an. Bauform eb_abo_datei()
 * (Einspeisebremse 0.9.28). Rueckgabe: array(Pfad, traegt das Abo).
 */
function cam_mqtt_abo_datei($schreiben = false)
{
    $p = cam_paths();
    $cfg = cam_config();
    $pfad = dirname($p['config']) . '/mqtt_subscriptions.cfg';
    $soll = cam_mqtt_praefix($cfg) . '/#';
    clearstatcache(true, $pfad);
    $roh = is_readable($pfad) ? (string) @file_get_contents($pfad) : '';
    $da = in_array($soll, array_map('trim', preg_split('/\r?\n/', $roh)), true);
    if ($schreiben && !empty($cfg['mqtt_enabled']) && $roh !== $soll . "\n"
        && is_dir(dirname($pfad))) {
        if (cam_datei_schreiben($pfad, $soll . "\n", 0644)) {
            cam_log('MQTT: Abo-Datei des Gateways gesetzt: ' . $pfad . ' -> ' . $soll);
            $da = true;
        }
    }
    return array($pfad, $da);
}

/** Der Themen-Praefix - EINE Stelle fuer Senden, Abraeumen und Leeren. */
function cam_mqtt_praefix($cfg)
{
    $t = trim((string) (isset($cfg['mqtt_topic']) ? $cfg['mqtt_topic'] : ''));
    return $t !== '' ? $t : 'acti';
}

/**
 * 1.9.48 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): Zeile im Reiter Test -
 * faellt das gespeicherte Themen-Praefix auf einen gemeinsamen Bereich unter haus/? Speichern und Zurueckspielen
 * weisen ein solches Praefix ab (cam_thema_pruefen()); ein schon gespeichertes bleibt in Betrieb und ist hier
 * rot, grau bei ausgeschaltetem MQTT. Rueckgabe array(stand, html).
 */
function cam_pruef_praefix_haus($cfg)
{
    $p = cam_mqtt_praefix($cfg);
    $b = hb_bereich($p);
    if ($b === '') {
        return array(1, sprintf(cam_t('HAUSBEREICH.A_JA'), cam_e($p)));
    }
    if (empty($cfg['mqtt_enabled'])) {
        return array(-1, sprintf(cam_t('HAUSBEREICH.A_AUS'), cam_e($p), cam_e($b)));
    }
    return array(0, sprintf(cam_t('HAUSBEREICH.A_NEIN'), cam_e($p), cam_e($b)));
}

/**
 * 1.9.48: einmal je Aenderung eine Protokollzeile, solange das Praefix auf einen gemeinsamen Bereich faellt;
 * der Versand bleibt, wie er ist. Gemerkt in data/praefix_haus_gemeldet.txt. Rueckgabe der Bereich oder ''.
 */
function cam_praefix_haus_melden($cfg, $merk = null)
{
    $p = cam_mqtt_praefix($cfg);
    if ($merk === null) {
        $pf = cam_paths();
        $merk = $pf['datadir'] . '/praefix_haus_gemeldet.txt';
    }
    $b = hb_melden_faellig($p, $merk);
    if ($b !== '') {
        cam_log(hb_logtext($p, $b));
    }
    return $b;
}

/**
 * Die Form des Doppelt-senden-Merkers: Praefix und fuer jedes Thema, ob es
 * retained geht. Aendert sich eines davon, gilt der alte Merker nicht, und der
 * volle Satz geht einmal hinaus.
 *
 * Anlass: Regeln/07, "Wer auf Retain umstellt, braucht nach dem Update einen
 * Vollversand" - an dieser Linie am Geraet gemessen (1.9.19, 10.09.2026: von
 * 14 zurueckbehaltenen Themen standen 5 im Broker, weil der Merker unter /tmp
 * das Update ueberlebt). Bis 1.9.21 nie behoben; ein Merker aus einer
 * Vorfassung liess unveraenderte Werte weiter liegen (Fall R9).
 */
function cam_mqtt_form($praefix, array $schluessel)
{
    $teile = array();
    foreach ($schluessel as $k) {
        $teile[] = $k . (cam_mqtt_retained($k) ? ':r' : ':f');
    }
    return 'form2 ' . $praefix . ' ' . implode(',', $teile);
}

/**
 * Die Stamm-Themen, die 1.9.19 bis 1.9.21 retained sendeten und die seit
 * 1.9.22 fluechtig gehen (Regeln/07, Abschnitt 3):
 *   OK          "Adresse eingerichtet" - festgestellt vom Dienst aus seiner
 *               Konfiguration, nicht von der Kamera; und ok ist nie retained
 *               (Entscheidung vom 18.09.2026).
 *   ERREICHBAR  setzt der Dienst aus dem Erfolg seiner EIGENEN Abfrage - ein
 *               Ausfallmerker einer Geraeteschnittstelle (19.09.2026).
 *   FEHLER      Fehlschlaege in Folge, derselbe Fall.
 *   PUSHAKTIV   Push-Fenster nach einer Aufnahme, PTEST Test-Push fuer 300 s:
 *               beide werden allein durch die Uhr falsch (24.09.2026).
 */
function cam_mqtt_altlast_staemme()
{
    return array('OK', 'ERREICHBAR', 'FEHLER', 'PUSHAKTIV', 'PTEST');
}

/** Die Altthemen der eingerichteten Kameras, ohne Praefix (OK, OK2, ...). */
function cam_mqtt_altlast_liste()
{
    $felder = cam_basisfelder();
    $aus = array();
    foreach (cam_kameras() as $id) {
        foreach (cam_mqtt_altlast_staemme() as $s) {
            if (!isset($felder[$s]) || empty($felder[$s][5])) { continue; }
            if (empty($felder[$s][6]) && $id !== 1) { continue; }
            $aus[] = $s . cam_sx($id);
        }
    }
    return $aus;
}

/** Nur einmal je Zeitraum ins Protokoll - eine Zeile je Minute waere Laerm. */
function cam_log_selten($schluessel, $text, $sekunden = 3600)
{
    $d = cam_paths()['tmp'];
    $f = $d . '/gemeldet_' . preg_replace('/[^a-z0-9_]/', '', (string) $schluessel);
    $roh = is_file($f) ? trim((string) @file_get_contents($f)) : '';
    if (preg_match('/^[0-9]{1,12}\z/', $roh) && abs(time() - (int) $roh) < (int) $sekunden) {
        return;
    }
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    @file_put_contents($f, (string) time());
    cam_log($text);
}

/**
 * Den Broker fragen, welche der Themen $themen er zurueckbehaelt - in EINER
 * Verbindung, ein SUBSCRIBE mit allen Filtern.
 *
 * Rueckgabe array('lage' => 'ok'|'unbekannt', 'belegt' => array(thema => true)).
 * 'ok' heisst: der Broker hat die Anmeldung (CONNACK 0) UND jeden Filter
 * (SUBACK-Rueckgabe unter 0x80, je Filter ein Byte) bestaetigt; was dann
 * nicht unter 'belegt' steht, ist leer. 'unbekannt': er war nicht zu fragen
 * (keine Wurzel, keine general.json, keine Verbindung, Anmeldung abgewiesen,
 * Filter abgelehnt, keine Antwort) - das heisst nie "nichts belegt".
 *
 * Warum ueberhaupt fragen: das Abraeumen laeuft ueber den UDP-Eingang des
 * Gateways, und dort meldet fwrite() auch fuer ein verworfenes Datagramm
 * Erfolg (Regeln/07, "Ein Absender merkt nichts davon", Nachtrag 19.09.2026).
 * Belegt ist das Abraeumen erst, wenn der Broker selbst sagt, dass nichts
 * mehr dasteht.
 *
 * MQTT 3.1.1 von Hand, nur CONNECT, SUBSCRIBE (QoS 0) und DISCONNECT - ohne
 * fremde Bibliothek. Bauart bw_mqtt_behalten_liste() (Beschattungswaechter
 * 0.9.21, dort aus Tibber 0.9.19 und KODI-NG 1.2.10). Belegt ist ein Thema
 * nur am EMPFANGENEN Paket mit Retain-Merkmal und nicht leerer Nutzlast. Die
 * Anmeldung nimmt Brokeruser/Brokerpass aus der general.json (Regeln/07,
 * Abschnitt 2); das Kennwort steht nur im CONNECT-Paket, nie in einem
 * Protokoll und nie auf einer Kommandozeile.
 */
function cam_mqtt_behalten_liste(array $themen)
{
    $aus = array('lage' => 'unbekannt', 'belegt' => array());
    $soll = array();
    foreach ($themen as $t) {
        if ((string) $t !== '') { $soll[(string) $t] = true; }
    }
    if (!$soll) {
        $aus['lage'] = 'ok';
        return $aus;
    }
    $p = cam_paths();
    if ($p['lbhome'] === '') { return $aus; }
    $d = @json_decode((string) @file_get_contents(
             $p['lbhome'] . '/config/system/general.json'), true);
    if (!is_array($d) || !isset($d['Mqtt']) || !is_array($d['Mqtt'])) { return $aus; }
    $m = $d['Mqtt'];
    $hol = function ($k) use ($m) {
        return (isset($m[$k]) && is_scalar($m[$k])) ? (string) $m[$k] : '';
    };
    $host = trim($hol('Brokerhost'));
    if ($host === '' || $host === 'localhost') { $host = '127.0.0.1'; }
    $port = (int) $hol('Brokerport');
    if ($port <= 0 || $port > 65535) { $port = 1883; }
    $benutzer = $hol('Brokeruser');
    $kennwort = $hol('Brokerpass');

    $errno = 0;
    $errstr = '';
    $s = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, 2);
    if (!$s) { return $aus; }
    stream_set_timeout($s, 1);

    $zk = function ($t) { return pack('n', strlen($t)) . $t; };
    $laenge = function ($n) {
        $o = '';
        do {
            $b = $n % 128;
            $n = intdiv($n, 128);
            if ($n > 0) { $b |= 128; }
            $o .= chr($b);
        } while ($n > 0);
        return $o;
    };
    /* Genau $n Bytes lesen oder null - bei Zeitablauf und Verbindungsende. */
    $lies = function ($n) use ($s) {
        $d = '';
        /* bis 1.9.34 ohne Frist: ein Broker, der ein Paket ankuendigt und nur tropfenweise liefert, hielt den Leser fest. Schweigt er ganz, greift schon stream_set_timeout(). */
        $lies_bis = cam_uhr() + 5.0;
        while (strlen($d) < $n) {
            if (cam_uhr() >= $lies_bis) { return null; }
            $t = @fread($s, $n - strlen($d));
            if ($t === false || $t === '') {
                $meta = stream_get_meta_data($s);
                if (!empty($meta['timed_out']) || !empty($meta['eof']) || feof($s)) { return null; }
                continue;
            }
            $d .= $t;
        }
        return $d;
    };
    /* Ein Paket: array(kopfbyte, rumpf) oder null. */
    $paket = function () use ($lies) {
        $k = $lies(1);
        if ($k === null) { return null; }
        $n = 0;
        $mult = 1;
        for ($i = 0; $i < 4; $i++) {
            $b = $lies(1);
            if ($b === null) { return null; }
            $n += (ord($b) & 127) * $mult;
            $mult *= 128;
            if (!(ord($b) & 128)) { break; }
        }
        $r = ($n > 0) ? $lies($n) : '';
        return ($r === null) ? null : array(ord($k), $r);
    };

    $flags = 0x02;                                  // saubere Sitzung
    $nutz = $zk('acrueck' . getmypid());
    if ($benutzer !== '') {
        $flags |= 0x80;
        // Ein Kennwort ohne Benutzer laesst MQTT 3.1.1 nicht zu.
        if ($kennwort !== '') { $flags |= 0x40; }
    }
    $kopf = $zk('MQTT') . chr(4) . chr($flags) . pack('n', 10);
    if ($benutzer !== '') {
        $nutz .= $zk($benutzer);
        if ($kennwort !== '') { $nutz .= $zk($kennwort); }
    }
    if (@fwrite($s, chr(0x10) . $laenge(strlen($kopf . $nutz)) . $kopf . $nutz) !== false) {
        $ack = $paket();
        /* CONNACK: Art 2, zweites Byte 0 = angenommen. Jeder andere Wert
           (5 = nicht berechtigt) heisst "nicht zu fragen" - nie "leer". */
        if ($ack !== null && ($ack[0] >> 4) === 2 && strlen($ack[1]) >= 2 && ord($ack[1][1]) === 0) {
            $sub = pack('n', 1);
            foreach (array_keys($soll) as $t) { $sub .= $zk($t) . chr(0); }
            @fwrite($s, chr(0x82) . $laenge(strlen($sub)) . $sub);
            $bestaetigt = false;
            $abgelehnt = false;
            $ende = cam_uhr() + 3.0;
            while (cam_uhr() < $ende) {
                $pk = $paket();
                if ($pk === null) { break; }           // Zeitablauf: nichts mehr gekommen
                $art = $pk[0] >> 4;
                if ($art === 9) {
                    /* Je Filter ein Rueckgabebyte hinter der Paketkennung;
                       0x80 heisst abgelehnt. Ein Broker, der das Lesen
                       verweigert, schickt danach nichts - ungeprueft hiesse
                       das "nichts belegt" (Muster 11 der Nachlese). */
                    $rc = (string) substr($pk[1], 2);
                    if (strlen($rc) !== count($soll)) { $abgelehnt = true; }
                    for ($i = 0; $i < strlen($rc); $i++) {
                        if (ord($rc[$i]) >= 0x80) { $abgelehnt = true; }
                    }
                    if ($abgelehnt) { break; }
                    $bestaetigt = true;
                    // Zurueckbehaltenes kommt unmittelbar nach dem SUBACK.
                    $ende = min($ende, cam_uhr() + 1.0);
                } elseif ($art === 3 && strlen($pk[1]) >= 2) {
                    $tl = unpack('n', substr($pk[1], 0, 2));
                    $t = substr($pk[1], 2, $tl[1]);
                    $versatz = 2 + $tl[1] + ((($pk[0] >> 1) & 3) > 0 ? 2 : 0);
                    $wert = (string) substr($pk[1], $versatz);
                    // Am empfangenen Paket: nur mit gesetztem Retain-Merkmal.
                    if (isset($soll[$t]) && ($pk[0] & 1) && $wert !== '') {
                        $aus['belegt'][$t] = true;
                        if (count($aus['belegt']) === count($soll)) { break; }
                    }
                }
            }
            if ($bestaetigt && !$abgelehnt) {
                $aus['lage'] = 'ok';
            } else {
                $aus['belegt'] = array();
            }
        }
        @fwrite($s, chr(0xE0) . chr(0));
    }
    fclose($s);
    return $aus;
}

/**
 * Welche Altwerte muessen in diesem Lauf noch abgeraeumt werden?
 *
 * Rueckgabe array('lage' => 'erledigt'|'belegt'|'unbekannt',
 *                 'themen' => array(<thema ohne praefix>, ...)).
 *
 * Solange der Merker nicht liegt, wird in jedem Lauf der Broker nach allen
 * Themen aus cam_mqtt_altlast_liste() gefragt: keines belegt -> Merker
 * schreiben, nichts abraeumen ('erledigt'); einige belegt -> genau diese
 * ('belegt'), kein Merker; nicht zu fragen -> alle ('unbekannt'), KEIN
 * Merker - dann raeumt jeder Lauf ab (Grenze, README). Der Merker entsteht
 * NUR aus der Antwort des Brokers, nie aus dem Senden (Regeln/07 Nachtrag
 * 19.09.2026, am Geraet belegt: Merker gesetzt, Altwert stand weiter).
 *
 * Kennung "leer-bestaetigt <praefix>: <Themenliste>": ein anderes Praefix
 * oder eine andere Kameraliste gilt nicht. Er liegt im Datenordner, den
 * purge_installation bei jedem Update abraeumt - dann wird einmal
 * nachgefragt. Bauart bw_mqtt_altlast() (Beschattungswaechter 0.9.21).
 */
function cam_mqtt_altlast($praefix)
{
    $praefix = (string) $praefix;
    $liste = cam_mqtt_altlast_liste();
    if (!$liste) {
        return array('lage' => 'erledigt', 'themen' => array());
    }
    $p = cam_paths();
    $merker = $p['datadir'] . '/retain_altlast_bestaetigt';
    $kennung = 'leer-bestaetigt ' . $praefix . ': ' . implode(' ', $liste);
    clearstatcache(true, $merker);
    if (is_file($merker) && trim((string) @file_get_contents($merker)) === $kennung) {
        return array('lage' => 'erledigt', 'themen' => array());
    }
    $voll = array();
    foreach ($liste as $t) { $voll[] = $praefix . '/' . $t; }
    $f = cam_mqtt_behalten_liste($voll);
    if ($f['lage'] === 'ok' && !$f['belegt']) {
        if (!is_dir($p['datadir'])) { @mkdir($p['datadir'], 0775, true); }
        if (@file_put_contents($merker, $kennung . "\n") !== false) {
            cam_log('MQTT: unter ' . $praefix . '/ steht keiner der frueher zurueckbehaltenen Werte '
                . 'mehr im Broker (' . implode(', ', $liste) . '; vom Broker bestaetigt).');
        }
        return array('lage' => 'erledigt', 'themen' => array());
    }
    if ($f['lage'] === 'ok') {
        $l = strlen($praefix) + 1;
        $t = array();
        foreach (array_keys($f['belegt']) as $v) { $t[] = substr($v, $l); }
        cam_log_selten('altlast_belegt', 'MQTT: im Broker stehen noch zurueckbehaltene Altwerte unter '
            . $praefix . '/ (' . implode(', ', $t) . ') - sie gehen mit leerer Nutzlast unmittelbar '
            . 'vor dem gueltigen Wert hinaus; der naechste Lauf fragt wieder nach.');
        return array('lage' => 'belegt', 'themen' => $t);
    }
    /* Ohne Antwort des Brokers hoechstens EINMAL JE STUNDE blind abraeumen
       (M9, Hinweis H1 der Pruefung 29.09.2026). Bis 1.9.22 gingen dann in
       JEDEM Takt fuenf leere retain hinaus, jedes vom Wert gefolgt - bei
       einer Kamera 12 statt 2 Datagramme je Minute, ohne Ende, und der
       Miniserver sah jede Minute kurz einen leeren Wert. Der Zeitpunkt liegt
       im Datenordner; ein Update raeumt ihn ab, danach wird einmal
       abgeraeumt. */
    $blind = $p['datadir'] . '/retain_altlast_blind_am';
    clearstatcache(true, $blind);
    $zuletzt = is_file($blind) ? trim((string) @file_get_contents($blind)) : '';
    if (preg_match('/^[0-9]{1,12}\z/', $zuletzt) && abs(time() - (int) $zuletzt) < 3600) {
        return array('lage' => 'unbekannt', 'themen' => array());
    }
    if (!is_dir($p['datadir'])) { @mkdir($p['datadir'], 0775, true); }
    @file_put_contents($blind, (string) time());
    cam_log_selten('altlast_unbekannt', 'MQTT: der Broker liess sich nicht befragen (Brokerhost, '
        . 'Brokerport und Zugangsdaten in general.json) - die frueher zurueckbehaltenen Werte unter '
        . $praefix . '/ (' . implode(', ', $liste) . ') gehen deshalb hoechstens einmal je Stunde mit '
        . 'leerer Nutzlast unmittelbar vor dem gueltigen Wert hinaus. Siehe README.', 86400);
    return array('lage' => 'unbekannt', 'themen' => $liste);
}

/**
 * Die Themen, die die Deinstallation leert: jedes, das eine veroeffentlichte
 * Fassung je retained gesendet hat - fuer ALLE vier Kameraplaetze, denn eine
 * Kamera, die inzwischen ausgetragen ist, hat ihre Themen im Broker gelassen.
 * Was nie retained ging (ALTER, HERZ, objekte, zaehler, frueher online und ts), bleibt
 * unberuehrt: eine leere Nachricht darauf loeschte nichts.
 */
function cam_mqtt_leer_themen()
{
    $aus = array();
    for ($id = 1; $id <= CAM_MAX; $id++) {
        foreach (cam_mqtt_leer_themen_kamera($id) as $t) { $aus[] = $t; }
    }
    return $aus;
}

/** Dieselben Themen fuer EINEN Kameraplatz (M4: ausgetragene Kamera). */
function cam_mqtt_leer_themen_kamera($id)
{
    $felder = cam_basisfelder();
    $alt = cam_mqtt_altlast_staemme();
    $aus = array();
    $id = (int) $id;
    $sx = cam_sx($id);
    foreach ($felder as $n => $d) {
        if (empty($d[5])) { continue; }
        if (empty($d[6]) && $id !== 1) { continue; }
        if (!empty($d[7]) || in_array($n, $alt, true)) { $aus[] = $n . $sx; }
    }
    // Nur, was retained geht - das Lebenszeichen zaehler nie.
    foreach (cam_mqtt_zusatzthemen() as $k => $r) {
        if ($r) { $aus[] = $k . $sx; }
    }
    return $aus;
}

/**
 * Der Kameramerker (ACTiKamera-a2): welche Kameraplaetze hat der Minutentakt
 * zuletzt unter welchem Praefix gesendet? Er liegt im ARCHIVORDNER
 * (cam_datadir()) und nicht unter /tmp - dort war er nach jedem Neustart weg,
 * und eine ausgetragene Kamera blieb mit ihren Werten im Broker stehen. Den
 * Datenordner raeumt der Installer bei jedem Update ab; der Archivordner
 * bleibt. Bei einer Neuinstallation legt postinstall.sh ihn nach .alt.
 */
function cam_mqtt_kameramerker()
{
    return cam_datadir() . '/mqtt_kameras.json';
}

/**
 * Die gemerkten Kameraplaetze fuer dieses Praefix. null = kein Merker, ein
 * unlesbarer oder einer fuer ein anderes Praefix (dessen Themen hat der
 * Praefixwechsel in der Oberflaeche schon geleert).
 */
function cam_mqtt_kameras_gemerkt($praefix)
{
    $d = cam_json_lesen(cam_mqtt_kameramerker());
    if (!isset($d['praefix'], $d['kameras']) || !is_array($d['kameras'])
        || (string) $d['praefix'] !== (string) $praefix) {
        return null;
    }
    $aus = array();
    foreach ($d['kameras'] as $i) {
        if (is_int($i) && $i >= 1 && $i <= CAM_MAX && !in_array($i, $aus, true)) {
            $aus[] = $i;
        }
    }
    sort($aus);
    return $aus;
}

/** Den Kameramerker schreiben - nur, wenn er sich aendert, und unteilbar. */
function cam_mqtt_kameras_merken($praefix, array $ids)
{
    $liste = array();
    foreach ($ids as $i) {
        $i = (int) $i;
        if ($i >= 1 && $i <= CAM_MAX && !in_array($i, $liste, true)) { $liste[] = $i; }
    }
    sort($liste);
    if (cam_mqtt_kameras_gemerkt($praefix) === $liste) {
        return true;
    }
    $js = json_encode(array('praefix' => (string) $praefix, 'kameras' => $liste));
    return $js !== false && cam_datei_schreiben(cam_mqtt_kameramerker(), $js . "\n", 0644);
}

/**
 * Die retained Themen EINES ausgetragenen Kameraplatzes mit ihrem Fehlwert.
 * Nur, was retained geht - die frueheren Stammthemen (OK, ERREICHBAR ...)
 * gehen seit 1.9.22 fluechtig und bekommen keinen.
 *
 * Seit 1.9.32 (E-E9, Hausform G16/G21): Zahlenthemen bekommen -1 (BILDER,
 * CLIPS, ZEITRAFFER, PERSON, OBJEKTE, zeit_unix), Textthemen "-"
 * (letztes_bild, anlass, zeit; cam_mqtt_textthemen()). Die Entscheidungen 5
 * und 8 vom 29./30.09.2026 ("-" fuer ein entferntes Geraet) gelten damit nur
 * noch fuer Texte - ein Virtueller Eingang liest aus "-" keine Zahl.
 */
function cam_mqtt_strich_werte($id)
{
    $texte = cam_mqtt_textthemen();
    $sx = cam_sx($id);
    $aus = array();
    foreach (cam_mqtt_leer_themen_kamera($id) as $t) {
        if (cam_mqtt_retained($t)) {
            $stamm = ($sx !== '' && substr($t, -strlen($sx)) === $sx) ? substr($t, 0, -strlen($sx)) : $t;
            $aus[$t] = in_array($stamm, $texte, true) ? '-' : -1;
        }
    }
    return $aus;
}

/**
 * Die zurueckbehaltenen Themen leeren - fuer uninstall/uninstall
 * (bin/cam_cron.php --mqtt-leeren). Schreibt kein Protokoll und legt nichts an.
 *
 * Geloescht wird ueber den UDP-Eingang des Gateways, "retain <thema> " mit
 * leerer Nutzlast. VOR der ersten Runde und nach jeder wird der Broker
 * gefragt (cam_mqtt_behalten_liste()); hinaus geht nur, was dort noch steht,
 * hoechstens $runden Runden. Steht nichts da, geht nichts hinaus. Ist der
 * Broker nicht zu fragen, gehen alle Themen in jeder Runde hinaus, und die
 * Ausgabe sagt, dass nicht nachgelesen wurde. Geleert wird auch bei
 * ausgeschaltetem MQTT: was eine fruehere Einstellung retained gesendet hat,
 * steht sonst fuer immer im Broker. Bis 1.9.21 raeumte die Deinstallation
 * nichts ab (Faelle U1-U6). Bauart bw_mqtt_leeren() (Beschattungswaechter
 * 0.9.21).
 *
 * Rueckgabe 0 geleert oder nicht nachpruefbar, 1 es steht noch etwas bzw.
 * der Eingang war nicht erreichbar, 2 nicht moeglich.
 */
function cam_mqtt_leeren($runden = 3, $pause_us = 1000000)
{
    /* Seit 1.9.23 steht der Lauf in cam_mqtt_leeren_lauf(): die Oberflaeche
       leert damit beim Praefixwechsel und beim Abschalten (M2/M3) und der
       Minutentakt eine ausgetragene Kamera (M4). Die Ausgabe hier - die der
       Deinstallation - ist Wort fuer Wort dieselbe wie bis 1.9.22. */
    $l = cam_mqtt_leeren_lauf(cam_mqtt_praefix(cam_config(false)), null, $runden, $pause_us);
    foreach ($l['zeilen'] as $z) {
        echo $z . "\n";
    }
    return $l['rc'];
}

/**
 * Zurueckbehaltene Themen unter $w/ leeren und beim Broker nachlesen.
 * $themen null = alle aus cam_mqtt_leer_themen(), sonst diese (ohne Praefix).
 * Rueckgabe array('rc' => 0|1|2 wie cam_mqtt_leeren(), 'zeilen' => Meldungen
 * mit <OK>/<INFO>/<WARNING> vorn, ohne Zeilenende).
 */
function cam_mqtt_leeren_lauf($w, $themen = null, $runden = 3, $pause_us = 1000000)
{
    $w = (string) $w;
    $aus = array();
    $gw = cam_mqtt_zustand_pruefen();
    if (empty($gw['udpport'])) {
        $aus[] = '<INFO> MQTT: in der general.json steht kein UDP-Eingangsport des Gateways - '
           . 'zurueckbehaltene Themen unter ' . $w . '/ wurden nicht geleert.';
        return array('rc' => 2, 'zeilen' => $aus);
    }
    $alle = array();
    foreach (($themen === null ? cam_mqtt_leer_themen() : (array) $themen) as $t) { $alle[] = $w . '/' . $t; }
    $n = count($alle);
    $f = cam_mqtt_behalten_liste($alle);
    $nachgelesen = ($f['lage'] === 'ok');
    $offen = $nachgelesen ? array_keys($f['belegt']) : $alle;
    if ($nachgelesen && !$offen) {
        $aus[] = '<OK> MQTT: der Broker bestaetigt: keines der ' . $n . ' Themen unter ' . $w
           . '/ steht zurueckbehalten - nichts zu leeren.';
        return array('rc' => 0, 'zeilen' => $aus);
    }
    $eno = 0;
    $etxt = '';
    $fp = @stream_socket_client('udp://127.0.0.1:' . (int) $gw['udpport'], $eno, $etxt, 2);
    if (!$fp) {
        $aus[] = '<WARNING> MQTT: der UDP-Eingang des Gateways ist nicht erreichbar (Port '
           . (int) $gw['udpport'] . ') - zurueckbehaltene Themen unter ' . $w
           . '/ wurden nicht geleert.';
        return array('rc' => 1, 'zeilen' => $aus);
    }
    $zu_leeren = count($offen);
    $datagramme = 0;
    $gelaufen = 0;
    for ($r = 1; $r <= max(1, (int) $runden) && $offen; $r++) {
        if ($r > 1) { usleep((int) $pause_us); }
        $gelaufen = $r;
        $ac_dg = 0;
        foreach ($offen as $t) {
            /* Die Pause zwischen zwei Datagrammen gehoert in die Sendefunktion
               (Regeln/07, M8) - seit 1.9.32 auch beim Leeren (A10). */
            if ($ac_dg++ > 0) { usleep(CAM_MQTT_PAUSE_US); }
            // Ein Leerzeichen hinter dem Thema, sonst keine Nutzlast: die
            // Form, die das Gateway als Loeschung liest (Regeln/07,
            // Nachtrag 19.09.2026: mqttgateway.pl:281, :311-315, :357).
            if (@fwrite($fp, 'retain ' . $t . ' ') !== false) { $datagramme++; }
        }
        usleep(300000);     // dem Gateway Zeit bis zum Broker lassen
        $f = cam_mqtt_behalten_liste($offen);
        if ($f['lage'] === 'ok') {
            $nachgelesen = true;
            $offen = array_keys($f['belegt']);
        } else {
            $nachgelesen = false;
        }
    }
    fclose($fp);
    $aus[] = '<INFO> MQTT: ' . $zu_leeren . ' von ' . $n . ' Themen unter ' . $w . '/ mit leerer Nutzlast '
       . 'an den UDP-Eingang ' . (int) $gw['udpport'] . ' des Gateways gesendet (' . $gelaufen
       . ' Runde(n), ' . $datagramme . ' Datagramme).';
    if ($nachgelesen && !$offen) {
        $aus[] = '<OK> MQTT: der Broker bestaetigt: keines der ' . $n . ' Themen steht mehr '
           . 'zurueckbehalten.';
        return array('rc' => 0, 'zeilen' => $aus);
    }
    if ($nachgelesen) {
        $aus[] = '<WARNING> MQTT: ' . count($offen) . ' Themen stehen noch zurueckbehalten im Broker ('
           . implode(', ', array_slice($offen, 0, 5)) . (count($offen) > 5 ? ', ...' : '')
           . '). Von Hand: mosquitto_pub -r -n -t <thema> (mit den Broker-Zugangsdaten).';
        return array('rc' => 1, 'zeilen' => $aus);
    }
    $aus[] = '<INFO> MQTT: der Broker liess sich nicht befragen - nicht nachgelesen. Der UDP-Eingang '
       . 'verwirft unter Last Datagramme; was stehen bleibt, laesst sich mit '
       . 'mosquitto_pub -r -n -t <thema> von Hand loeschen.';
    return array('rc' => 0, 'zeilen' => $aus);
}

/* ==================================================================
 * Sprache (Pflicht: Deutsch und Englisch)
 *
 * Englisch ist die Rueckfallebene, nicht Deutsch: wer eine dritte Sprache
 * eingestellt hat, versteht eher Englisch. Deshalb muss language_en.ini
 * immer vollstaendig sein.
 * ================================================================== */

function cam_sprache()
{
    $sprache = 'de';
    if (class_exists('LBSystem', false) && method_exists('LBSystem', 'lblanguage')) {
        $sprache = LBSystem::lblanguage();
    } elseif (getenv('LBLANG')) {
        $sprache = getenv('LBLANG');
    }
    $sprache = strtolower(substr((string) $sprache, 0, 2));
    return in_array($sprache, array('de', 'en'), true) ? $sprache : 'en';
}

/**
 * Text zu einem Schluessel "ABSCHNITT.SCHLUESSEL".
 *
 * Ist der Schluessel unbekannt, wird er selbst zurueckgegeben - so faellt
 * beim Durchsehen sofort auf, was noch fehlt, statt dass die Seite leer
 * bleibt.
 */
function cam_t($schluessel)
{
    static $texte = null;
    if ($texte === null) {
        // Installiert liegen die Dateien unter
        // <wurzel>/templates/plugins/<ordner>/lang/. Ohne Wurzel (Archiv,
        // Pruefordner) neben dem Plugin - nie ab / und nie unter einem
        // festen Systempfad: bis 1.9.21 wurde dann
        // /templates/plugins/html/lang bzw. unter dem festen Heimpfad
        // gelesen (in WSL gemessen, Pruefung-ACTiKamera-1.9.22, T1 und T2).
        $p = cam_paths();
        $pfad = '';
        if ($p['lbhome'] !== '') {
            $pfad = $p['lbhome'] . '/templates/plugins/' . $p['ordner'] . '/lang';
        }
        if ($pfad === '' || !is_dir($pfad)) {
            // Nicht installiert (Archiv, Entwicklung): neben dem Plugin.
            $pfad = dirname(dirname(__DIR__)) . '/templates/lang';
        }
        $texte = @parse_ini_file($pfad . '/language_' . cam_sprache() . '.ini',
                                 true, INI_SCANNER_RAW);
        if (!is_array($texte)) { $texte = array(); }
        $rueck = @parse_ini_file($pfad . '/language_en.ini', true, INI_SCANNER_RAW);
        if (is_array($rueck)) { $texte = array_replace_recursive($rueck, $texte); }
        // parse_ini_file mit INI_SCANNER_RAW liefert die Werte samt der
        // Anfuehrungszeichen zurueck, in die sie in der Datei stehen muessen.
        // Die gehoeren nicht in die Ausgabe.
        foreach ($texte as $ab => $paare) {
            if (!is_array($paare)) { continue; }
            foreach ($paare as $s => $w) {
                $texte[$ab][$s] = trim((string) $w, '"');
            }
        }
    }
    list($a, $s) = array_pad(explode('.', $schluessel, 2), 2, '');
    return isset($texte[$a][$s]) ? $texte[$a][$s] : $schluessel;
}


/**
 * 1.9.42: Die Beschreibung dieser Linie fuer das gemeinsame Sicherungsmodul
 * (Werkzeuge/gemeinsam/sicherung.php, Auftrag des Hausherrn 12.11.2026, Welle 1,
 * Gruppe 5a). Lesen, Pruefen und Zurueckspielen macht das Modul; bis 1.9.41 stand
 * hier eine eigene Schleife (cam_sicherung_lesen()). Gemessen 15.11.2026 mit
 * Werkzeuge/sicherung_pruefstand.py --profil ist an 1.9.41: ein unbekannter
 * Schluessel oben wies die ganze Datei ab, eine Datei ohne Kennzeichen oder mit
 * dem eines anderen Plugins wurde gelesen wie eine eigene, und der Knopf
 * "Einstellungen zurueckspielen" wirkte ohne Haken.
 *
 * Kennzeichen: bis 1.9.41 schrieb der Knopf _plugin = "ACTi Kamera (<Ordner>),
 * Fassung <Fassung>" (seit 1.9.23, gemessen an allen Fassungen 1.9.14 bis
 * 1.9.41) - mit Leerzeichen, Klammern und Ordner keine Namensform, die das Modul
 * annimmt. Seit 1.9.42 traegt die Datei den Namen des Repositorys (Regeln/05,
 * Punkt 1); das alte Kennzeichen nimmt 'kennzeichen_frueher_muster' weiter an.
 * 1.9.14 bis 1.9.22 schrieben keinen Kopf; eine solche Datei ist nicht sicher von
 * einer fremden zu unterscheiden und wird abgewiesen (Entscheidung des Hausherrn
 * 12.11.2026).
 *
 * Wie bisher: bekannt ist jeder Schluessel aus cam_alle_vorgaben() (je Kamera und
 * pluginweit); jeder Wert geht durch cam_wert_pruefen() mit dem Satz
 * TEXT.SICH_WERT; eine halb gueltige Datei aendert nichts, alle Beanstandungen
 * werden gesammelt; ein fehlender Schluessel aus cam_vorgaben() weist die Datei
 * ab. Was fehlen darf, behaelt den geltenden Wert und wird jetzt genannt: die
 * Felder je Kamera (wie bisher, bis 1.9.41 still), die Spaetliste
 * cam_sicherung_spaeter() und die Sprachansagen (seit 1.9.35; bis 1.9.41 setzte
 * cam_ansage_sicherung_vor() sie still auf den geltenden Wert). Ein leeres Token
 * laesst das geltende stehen (Regel 3 des Moduls; bis 1.9.41 eigener Satz
 * TEXT.SICH_TOKEN_BEHALTEN). Eine Datei mit Sprechtoken wird abgewiesen; die
 * Vermerke ansage_token_herkunft und ansage_aus_datei kommen nie aus einer Datei.
 */
function cam_sicherung_beschreibung()
{
    $p = cam_paths();
    $tts = array_merge(array_keys(ansage_werk_block()), ansage_geheim());
    $schluessel = array(
        'tts' => sicherung_block($tts, array('ziele' => sicherung_liste(array('art', 'wo', 'laut', 'sprache', 'ein'))
                                                        + array('fehlt' => 'behalten')))
                 + array(
                     'sichern' => 'ansage_sicherung_bereinigen',
                     'pruefen' => function ($w, $k = '', $neu = null, $roh = null) {
                         /* 1.9.35: eine Sicherung dieses Plugins traegt nie ein Sprechtoken - traegt die Datei eines,
                          * wird sie abgewiesen. Gemessen am Block der DATEI, denn Regel 3 des Moduls setzt ein leeres
                          * Feld vorher auf den geltenden Wert. */
                         if (ansage_sicherung_mangel($roh) || cam_ansage_wert('tts', ansage_sicherung_bereinigen($w)) !== true) {
                             return ac_e(sprintf(cam_t('TEXT.SICH_WERT'), 'tts', 'ansage'));
                         }
                         return '';
                     },
                     'wandeln' => function ($w) {
                         $g = '';
                         return ansage_wert_pruefen(ansage_sicherung_bereinigen($w), $g, cam_ansage_modi());
                     }),
        'ansage_regeln' => sicherung_block(array_keys(ansage_regeln_vorgaben())),
        'ansage_haken' => sicherung_block(array('kamera')),
        'meldung'      => meld_sicherung_knoten(cam_ansage_anlaesse(), cam_meld_k()),     // 1.9.48
        'notify' => sicherung_block(array('push', 'push_minutes')),
        'schaubild' => schaubild_sicherung_knoten(array('t' => 'cam_t')),
    );
    foreach (cam_sicherung_fehlen_darf() as $s) {
        if (!isset($schluessel[$s])) { $schluessel[$s] = array(); }
        $schluessel[$s]['fehlt'] = 'behalten';
    }
    return array(
        'kennzeichen' => 'LoxBerry-Plugin-ACTiKamera',
        'kennzeichen_frueher_muster' => '/^ACTi Kamera \([A-Za-z0-9_.\-]{1,64}\)(, Fassung [A-Za-z0-9_.\-]{1,32})?\z/',
        'hinweis' => cam_t('TEXT.SICH_KOPF_HINWEIS'),
        /* _fassung aus der Plugin-Datenbank bzw. plugin.cfg - keine fuenfte Stelle neben den vier, die
         * Werkzeuge/fassung_setzen.py pflegt. */
        'home' => (string) $p['lbhome'], 'ordner' => (string) $p['ordner'],
        'plugin_cfg' => dirname(dirname(__DIR__)) . '/plugin.cfg',
        'vorgaben' => cam_alle_vorgaben(),
        'schluessel' => $schluessel,
        'nie_aus_datei' => array('ansage_token_herkunft', 'ansage_aus_datei'),
        'pruefen' => function ($k, $w) {
            $g = cam_wert_pruefen((string) $k, $w);
            return $g === '' ? '' : ac_e(sprintf(cam_t('TEXT.SICH_WERT'), (string) $k, $g));
        },
        'vorbereiten' => 'cam_sicherung_vorbereiten',
        'jetzt' => 'cam_ansage_cfg',
        't' => 'cam_t',
    );
}

/**
 * 1.9.42: Was einer Sicherung dieser Linie fehlen darf (Regeln/05 Punkt 6 und 7):
 * die Felder je Kamera (bis 1.9.41 behielten sie still den geltenden Wert), die
 * Spaetliste cam_sicherung_spaeter() und die Sprachansagen. Sie behalten den
 * geltenden Wert, und die Meldung nennt sie.
 */
function cam_sicherung_fehlen_darf()
{
    $aus = array_merge(cam_sicherung_spaeter(), array('tts', 'ansage_regeln', 'ansage_haken'));
    foreach (array_keys(cam_alle_vorgaben()) as $k) {
        if (!array_key_exists($k, cam_vorgaben())) { $aus[] = $k; }
    }
    return $aus;
}

/**
 * 1.9.42: Vor dem Speichern (Rueckruf 'vorbereiten' des Moduls):
 *  - der Block tts wird wie bis 1.9.41 vervollstaendigt, und die geltenden
 *    Sprechtoken bleiben (die Sicherung traegt keine); kam er nicht aus der
 *    Datei, steht dort schon der geltende;
 *  - Regel dieser Linie seit 1.9.35 (bis 1.9.41 in cam_ansage_sicherung_vor()):
 *    ansage_aus_datei = 1 - nach dem Zurueckspielen gilt die Sprachausgabe der
 *    Sicherung, eine liegengebliebene ansage.json aus der Probe vom 01.11. wird
 *    nicht mehr uebernommen. Den Herkunftsvermerk ansage_token_herkunft haelt
 *    das Modul ('nie_aus_datei').
 */
function cam_sicherung_vorbereiten($neu, $jetzt, $r)
{
    if (!in_array('tts', $r['fehlt_behalten'], true) && isset($neu['tts']) && is_array($neu['tts'])) {
        $jt = (is_array($jetzt) && isset($jetzt['tts']) && is_array($jetzt['tts'])) ? $jetzt['tts'] : array();
        list($tv) = ansage_vervollstaendigen($neu['tts'], 'aus');
        $neu['tts'] = ansage_sicherung_tokens_behalten($tv, $jt);
    }
    $neu['ansage_aus_datei'] = 1;
    return $neu;
}

/**
 * Bestuende die EIGENE Sicherung jetzt das Zurueckspielen? (X-3)
 *
 * Seit 1.9.42 ueber das gemeinsame Sicherungsmodul: die Datei, die der Knopf
 * "Einstellungen sichern" liefert, gegen dieselbe Pruefung wie das
 * Zurueckspielen (sicherung_selbstpruefung()). Rueckgabe: die Namen der
 * Einstellungen, an denen es scheitern wuerde (leer = geht durch) - nie Werte.
 * Bis 1.9.25 merkte man das erst beim Umzug auf den zweiten LoxBerry: ein
 * gespeicherter Wert ausserhalb der Grenzen (von Hand oder aus einer alten
 * Fassung) liess die eigene Datei abweisen.
 */
function cam_rueckspiel_befund()
{
    $b = cam_sicherung_beschreibung();
    $j = cam_ansage_cfg();
    return sicherung_selbstpruefung($b, sicherung_bauen($b, cam_config()), $j);
}

/* ==================================================================
 * HAUSFORM 1.9.32 (Gruppe 25, 26.10.2026)
 *
 * Entscheidungen 1-3 und E-E1 bis E-E23 (Musterprojekt/
 * ENTSCHEIDUNGEN_GRUPPE25_ACTI.md), Entwurf entwurf_gruppe25_ac.txt
 * (Abschnitte 2 und 3). Lese-Regel und Spaetliste, Lebenszeichen ueber
 * MQTT, sofort senden, Namenstabelle, Befehlsbruecke, abgekoppelte
 * Aufnahme, Test-Push, Zeitraffer im Archiv, Protokoll und cron.err.
 * ================================================================== */

/**
 * Die Lese-Regel fuer Bestandsdateien (E-E11, E-E12, Pflicht N1): eine
 * EINGERICHTETE Datei - mindestens ein Schluessel ausser den selbst
 * erzeugten Token, dasselbe Kriterium wie cam_config_eingerichtet() - stammt
 * aus einer frueheren Fassung. Fehlt ihr endpunkt_ein, gilt 1 (der
 * HTTP-Lesezweig einer bestehenden Anlage bleibt erreichbar); fehlt ihr
 * mqtt_enabled, gilt 0 (die neue Vorgabe 1 kommt nicht still in eine alte
 * Anlage). Eine Neuinstallation ("{}", keine Datei, oder nur die Token, die
 * das erste Oeffnen der Oberflaeche schreibt) bekommt die neuen Vorgaben.
 *
 * Nicht das Merkwort-Kriterium der Beschattung: das erste Oeffnen der
 * Oberflaeche schreibt aktionstoken und ausloeser_token (index.php) - mit
 * cam_hat_token() waere jede Neuinstallation offen und ohne MQTT (Entwurf
 * probe_g25 L1a). Rueckgabe: Schluessel => Wert, die statt der Vorgabe gelten.
 * cam_config() wendet sie bei jedem Lesen an; postupgrade.sh schreibt
 * endpunkt_ein beim Update fest (Datei und Zweitschrift).
 */
function cam_uebergang($roh)
{
    if (!is_array($roh)) {
        return array();
    }
    $rest = $roh;
    foreach (cam_selbsterzeugte_schluessel() as $ac_s) {
        unset($rest[$ac_s]);
    }
    $u = array();
    if (count($rest) > 0) {
        if (!array_key_exists('endpunkt_ein', $roh)) {
            $u['endpunkt_ein'] = 1;
        }
        if (!array_key_exists('mqtt_enabled', $roh)) {
            $u['mqtt_enabled'] = 0;
        }
    }
    return $u;
}

/**
 * Die Spaetliste der Sicherung (Pflicht N2, E-E13): Schluessel, die erst seit
 * 1.9.32 in cam_vorgaben() stehen. Fehlen sie in einer Sicherung, ist das
 * keine Beanstandung; es gilt der GELTENDE Wert (cam_sicherung_lesen()
 * beginnt mit cam_config()), und der Hinweis sagt es.
 */
function cam_sicherung_spaeter()
{
    return array('endpunkt_ein', 'befehle_mqtt_ein');
}

/** Ist der HTTP-Lesezweig fuer Loxone an (Statuszeile, ?json)? E-E12. */
function cam_endpunkt_ein(array $cfg)
{
    return (int) (isset($cfg['endpunkt_ein']) ? $cfg['endpunkt_ein'] : 0) === 1;
}

/* ---------------- Lebenszeichen und Zusatzwerte (E2, N3; E-E7, E-E8) ---------------- */

/**
 * Das Lebenszeichen je Minutenlauf (E-E7, Pflicht N3): zaehler (eben von
 * cam_herzschlag() weitergezaehlt) und je Kamera OK und ERREICHBAR - alle
 * "publish", nie retained. OK und ERREICHBAR wechseln fast nie; nur im
 * Minuten-Lebenszeichen (und unter Gateway V2 mit "Noncached") kommen sie
 * nach einem Neustart des Miniservers binnen einer Minute wieder an. Sonst
 * stuende ERREICHBAR bis zu 30 Minuten auf dem Startwert 0, und die
 * Stoerungskette des Musterprojekts meldete faelschlich.
 *
 * Die Themen online und ts gibt es seit 1.9.32 nicht mehr: online war immer 1
 * und kam unter V2-Dedup genau einmal an, ts ist ein ISO-Text, aus dem ein
 * Virtueller Eingang nur die fuehrende Jahreszahl liest. Beide gingen nie
 * retained - im Broker ist nichts abzuraeumen.
 *
 * Zwei Aufrufe statt einem: der Reiter Test liest den Quelltext nach
 * cam_mqtt(array(...)) ab (cam_mqtt_quelltext_themen()), und zaehler muss dort
 * als Schluessel stehen. Zwischen beiden die Pause wie zwischen zwei
 * Datagrammen (M8).
 */
function cam_mqtt_lebenszeichen()
{
    $cfg = cam_config();
    if (empty($cfg['mqtt_enabled'])) {
        return 0;
    }
    $z = cam_herzzaehler();
    if ($z < 0) {
        return 0;
    }
    $ac_ok = array();
    foreach (cam_kameras() as $ac_id) {
        $ac_s = cam_state($ac_id);
        $ac_ok['OK' . cam_sx($ac_id)] = (int) $ac_s['ok'];
        $ac_ok['ERREICHBAR' . cam_sx($ac_id)] = (int) $ac_s['erreichbar'];
    }
    $n = cam_mqtt(array('zaehler' => $z));
    usleep(CAM_MQTT_PAUSE_US);
    return $n + cam_mqtt($ac_ok);
}

/** Zeitpunkt des letzten Bildes einer Kamera in Unix-Sekunden, -1 = keines (E-E8). */
function cam_zeit_unix($id)
{
    $l = cam_json_lesen(cam_kdatei($id, 'letztesbild', 'json'));
    if (empty($l['zeit'])) {
        return -1;
    }
    $t = strtotime((string) $l['zeit']);
    return ($t !== false && $t > 0) ? (int) $t : -1;
}

/**
 * Die Zusatzthemen, die cam_mqtt_zustand() SELBST mitsendet (Stamm => Wert
 * der Kamera $id) - EINE Quelle fuer den Versand und fuer die Pruefzeile
 * "Themenliste gegen Sendecode". zeit_unix<n> (Entscheidung 2, retained, -1
 * ohne Bild) geht damit im vollen Satz und - weil cam_snapshot()/cam_clip()
 * cam_mqtt_zustand() rufen - sofort nach jeder Aufnahme hinaus, genau einmal.
 */
function cam_mqtt_zustand_zusatz($id)
{
    return array('zeit_unix' => cam_zeit_unix($id));
}

/** Die Textthemen (alle anderen sind Zahlen): eine ausgetragene Kamera bekommt dort "-", sonst -1 (E-E9). */
function cam_mqtt_textthemen()
{
    return array('letztes_bild', 'anlass', 'zeit', 'objekte');
}

/* ---------------- Namenstabelle, V2-Hakenliste (E-E10) ---------------- */

/**
 * Der Name, den das MQTT-Gateway einem Thema als Virtuellen Eingang gibt
 * (Hausform G15-G23, Gedaechtnis mqtt-gateway-v2-verhalten): Praefix + "_" +
 * Thema, "/", "%" und Leerzeichen werden "_". Beispiele: acti_zaehler,
 * acti_OK, acti_BILDER2. EINE Stelle fuer Namenstabelle, Hakenliste und
 * Bausteinliste.
 */
function cam_gateway_name($praefix, $thema)
{
    return str_replace(array('/', '%', ' '), '_', (string) $praefix . '_' . (string) $thema);
}

/**
 * Die Namenstabelle: je gesendetes Thema (cam_mqtt_themenliste() - EINE Quelle
 * fuer Sendeliste, Reiter, Hakenliste und Bausteinliste) der Gateway-Name, die
 * Bauform (Virtueller Eingang bzw. Texteingang), die Bedeutung
 * (Sprachschluessel), der Wertebereich, ob zurueckbehalten, ob in der
 * V2-Hakenliste des Musterprojekts (14 Haken bei einer Kamera), ob
 * "Noncached" (OK und ERREICHBAR, N3) und die Stelle im Musterprojekt.
 */
function cam_mqtt_namenstabelle(array $cfg)
{
    $w = cam_mqtt_praefix($cfg);
    $felder = cam_basisfelder();
    $haken = array('zaehler', 'OK', 'ERREICHBAR', 'FEHLER', 'ALTER', 'BILDER', 'CLIPS', 'ZEITRAFFER',
                   'zeit_unix', 'PUSHAKTIV', 'PUSH', 'PERSON', 'OBJEKTE', 'PTEST');
    $noncached = array('OK', 'ERREICHBAR');
    $mp = array('OK' => 'ACTi-Kamera #1', 'ALTER' => 'ACTi-Kamera #2, Aufnahmen #17', 'BILDER' => 'ACTi-Kamera #3',
                'CLIPS' => 'ACTi-Kamera #4', 'ZEITRAFFER' => 'ACTi-Kamera #5', 'ERREICHBAR' => 'ACTi-Kamera #6',
                'FEHLER' => 'ACTi-Kamera #7', 'zeit_unix' => 'ACTi-Kamera #8', 'zaehler' => 'ACTi-Kamera #9',
                'PUSHAKTIV' => 'Aufnahmen #12', 'PUSH' => 'Aufnahmen #13', 'PERSON' => 'Aufnahmen #14',
                'OBJEKTE' => 'Aufnahmen #15', 'PTEST' => 'Aufnahmen #16');
    $texte = cam_mqtt_textthemen();
    $zusatz = cam_mqtt_zusatzthemen();
    $aus = array();
    foreach (cam_mqtt_themenliste() as $t => $d) {
        $stamm = $t;
        $kamera = 1;
        if (preg_match('/^(.*?)([2-9])\z/', $t, $m) && (int) $m[2] <= CAM_MAX
            && (isset($felder[$m[1]]) || array_key_exists($m[1], $zusatz))) {
            $stamm = $m[1];
            $kamera = (int) $m[2];
        }
        $text = in_array($stamm, $texte, true);
        if (isset($felder[$stamm])) {
            $bereich = $felder[$stamm][1] . ' … ' . $felder[$stamm][2];
        } elseif ($stamm === 'zaehler') {
            $bereich = '0 … 999';
        } elseif ($stamm === 'zeit_unix') {
            $bereich = cam_t('MQTT.B_UNIX');
        } else {
            $bereich = cam_t('MQTT.B_TEXT');
        }
        $aus[] = array('thema' => $t, 'stamm' => $stamm, 'kamera' => $kamera, 'voll' => $w . '/' . $t,
                       'name' => cam_gateway_name($w, $t), 'text' => $text, 'bez' => $d[1],
                       'bereich' => $bereich, 'retain' => (bool) $d[0],
                       'haken' => in_array($stamm, $haken, true),
                       'noncached' => in_array($stamm, $noncached, true),
                       'mp' => ($kamera === 1 && isset($mp[$stamm])) ? $mp[$stamm] : '');
    }
    return $aus;
}

/* ---------------- Gateway V2: Selbsttest der Haken (Nachtwelle N4, 1.9.34) ---------------- */

/** Die angehakten Themen des MQTT-Gateways V2 (gesund.php): Thema => Noncached, null = nicht lesbar. */
function cam_v2_abos($daten)
{
    return gesund_abos($daten);
}

/** Soll gegen Ist (gesund.php): array(1|0, fehlt, noncached_fehlt, noncached_zu_viel, angehakt, soll). */
function cam_v2_haken_abgleich(array $soll, array $abo)
{
    return gesund_haken_abgleich($soll, $abo);
}

/**
 * Das Soll fuer den Selbsttest: die Zeilen der Namenstabelle mit Haken (cam_mqtt_namenstabelle() - DIESELBE Funktion
 * wie die V2-Hakenliste im Reiter MQTT, Regeln/07), ohne Textthemen. Noncached wie in der Tabelle (OK, ERREICHBAR).
 */
function cam_v2_haken_soll(array $cfg)
{
    $aus = array();
    foreach (cam_mqtt_namenstabelle($cfg) as $z) {
        if (!$z['haken'] || $z['text']) {
            continue;
        }
        $aus[] = array('thema' => $z['voll'], 'name' => $z['name'], 'noncached' => (bool) $z['noncached']);
    }
    return $aus;
}

/**
 * Selbsttestzeile "Gateway V2: sind alle Datenpunkte der Hakenliste angehakt?" (Nachtwelle N4, Vorschrift Punkt 4):
 * array(1|0|2, Text ohne Markup). 1 alle Haken da und Noncached wie in der Hakenliste; 0 es fehlt ein Haken oder
 * Noncached stimmt nicht (mit Namen); 2 trifft nicht zu (MQTT dieses Plugins aus, Gateway V1) oder nicht
 * feststellbar (Fassung 0, keine Wurzel, subscriptions.json nicht lesbar). Liest nur.
 */
function cam_v2_haken_lage($cfg = null)
{
    if ($cfg === null) {
        $cfg = cam_config();
    }
    if (empty($cfg['mqtt_enabled'])) {
        return array(2, cam_t('TEST.V2_AUS'));
    }
    $m = cam_mqtt_zustand_pruefen();
    $fassung = (int) $m['fassung'];
    $home = (string) cam_paths()['lbhome'];
    if ($fassung === 0 || $home === '') {
        return array(2, cam_t('TEST.V2_UNKLAR'));
    }
    if ($fassung < 2) {
        return array(2, cam_t('TEST.V2_V1'));
    }
    $abo = cam_v2_abos(@json_decode((string) @file_get_contents($home . '/config/system/subscriptions.json'), true));
    if ($abo === null) {
        return array(2, cam_t('TEST.V2_UNKLAR'));
    }
    $liste = cam_v2_haken_soll($cfg);
    if (!$liste) {
        return array(2, cam_t('TEST.V2_LEER'));   // leere Hakenliste: kein Urteil (Hausform wie N7)
    }
    list($ok, $fehlt, $nc_fehlt, $nc_zuviel, $da, $soll) = cam_v2_haken_abgleich($liste, $abo);
    $txt = sprintf(cam_t('TEST.V2_ZAHL'), $da, $soll);
    if ($fehlt) {
        $txt .= ' ' . sprintf(cam_t('TEST.V2_FEHLT'), implode(', ', array_slice($fehlt, 0, 12))
            . (count($fehlt) > 12 ? ' …' : ''));
    }
    if ($nc_fehlt) {
        $txt .= ' ' . sprintf(cam_t('TEST.V2_NC_FEHLT'), implode(', ', $nc_fehlt));
    }
    if ($nc_zuviel) {
        $txt .= ' ' . sprintf(cam_t('TEST.V2_NC_ZUVIEL'), implode(', ', $nc_zuviel));
    }
    return array($ok, $txt);
}

/** Fakten fuer den Healthcheck (gesund.php). Liest nur: cam_datadir() legt Ordner an und bleibt deshalb aus. */
function cam_gesund_lage()
{
    $p = cam_paths();
    $cfg = cam_config(false);
    $roh = is_file($p['config']) ? json_decode((string) @file_get_contents($p['config']), true) : array();
    $b = array(gesund_b_konfig(!is_array($roh) || (cam_config_eingerichtet() && !cam_hat_token($roh))));
    $ordner = $p['archiv'];
    $eigen = trim((string) $cfg['archiv_pfad']);
    if ($eigen !== '') {
        if (is_dir($eigen) && is_writable($eigen)) {
            $ordner = rtrim($eigen, '/');
        } else {
            $b[] = array(4, cam_t('GESUND.ORDNER'));
        }
    }
    $herz = cam_herz_lesen($ordner . '/herzschlag.json');
    if (is_file(meld_merker_ersatz($ordner . '/herzschlag.json'))) { $b[] = array(4, cam_t('GESUND.DATEN')); }
    $ts = isset($herz['herz']) ? strtotime((string) $herz['herz']) : false;
    $alter = $ts ? abs(time() - $ts) : -1;
    $lauf = gesund_b_alter('LAUF', $alter, 900, 300);
    $takt = max(0, (int) $cfg['pruef_minuten']);
    $lb = gesund_laufzeit();
    $kameras = 0;
    $fehlt = array();
    $stumm = array();
    foreach (cam_kameras() as $id) {
        $k = cam_kcfg($id);
        if (trim((string) $k['host']) === '') { continue; }
        $kameras++;
        if ($k['pass'] !== '' && $k['user'] === '') { $fehlt[] = cam_t('TEXT.BENUTZER') . ' (' . cam_kname($id) . ')'; }
        $z = cam_betrieb($id, $ordner . '/betrieb' . cam_sx($id) . '.json');
        list($da, $alt) = cam_erreichbar_gealtert($z, $takt);
        if ($alt && $lauf === null && ($lb < 0 || $lb > 3 * $takt * 60)) {
            $b[] = array(4, cam_kname($id) . ': ' . cam_t('BILD.PRUEFUNG_ALT'));
        } elseif (!$alt && $takt > 0 && $da === 0 && cam_stumm($z)) {
            $stumm[] = cam_kname($id);
        }
    }
    if ($kameras > 0) {
        array_push($b, $lauf, gesund_b_fehlt($fehlt), gesund_b_stumm($stumm));
    } elseif ($b[0] === null) {
        $b[] = gesund_b_einrichten(cam_t('TEXT.ADRESSE_IP_ODER_HOSTNAME'));
    }
    $mqtt = !empty($cfg['mqtt_enabled']);
    return array('bereit' => $kameras > 0, 'befunde' => $b,
        'gut' => gesund_gut('LAUF', $alter, $takt === 0 ? cam_t('GESUND.PRUEFUNG_AUS') : ''),
        'mqtt' => $mqtt ? 'udp' : '', 'haken' => $mqtt ? cam_v2_haken_soll($cfg) : null);
}

/* ---------------- Test-Push (A4, A10; E-E6, E-E17) ---------------- */

/**
 * Den Test-Push setzen - EINE Stelle fuer cam.php?ptest=1 ('http'), den
 * Formularknopf im Reiter Test ('knopf') und die Befehlsbruecke ('mqtt').
 * Merker <tmp>/ptest = jetzt (PTEST=1 fuer 5 Minuten), Protokollzeile mit der
 * Quelle, danach SOFORT senden (A10: bis 1.9.31 kam PTEST erst mit dem
 * naechsten Minutenlauf; der Minutenlauf danach findet keine Aenderung mehr,
 * beide teilen den Merker mqtt_letzte.json). Bauart fer_befehl_testpush()
 * (Ferien 1.2.29). Rueckgabe array('ok' => bool, 'grund' => Text).
 */
function cam_testpush($quelle)
{
    $t = cam_paths()['tmp'];
    if (!is_dir($t)) {
        @mkdir($t, 0775, true);
    }
    $ok = @file_put_contents($t . '/ptest', (string) time()) !== false;
    $wege = array('http' => 'ueber den Endpunkt (Aktionstoken)', 'knopf' => 'ueber den Knopf im Reiter Test',
                  'mqtt' => 'ueber MQTT (Befehlsbruecke)', 'schaubild' => 'ueber den Reiter Schaubild');
    cam_log('Test-Pushnachricht ausgeloest ' . (isset($wege[$quelle]) ? $wege[$quelle] : 'ueber ' . (string) $quelle)
        . ($ok ? ' - PTEST=1 fuer 5 Minuten' : ' - der Merker liess sich NICHT schreiben: ' . $t . '/ptest'));
    if ($ok) {
        cam_mqtt_zustand();
    }
    return array('ok' => $ok, 'grund' => $ok ? '' : 'Merker nicht geschrieben');
}

/* ---------------- Abgekoppelte Aufnahme (E-E3, E-E4, Pflicht N4) ---------------- */

/** Der Weg einer abgekoppelten Aufnahme fuer das Protokoll. */
function cam_aufnahme_weg($quelle)
{
    return $quelle === 'schaubild' ? 'ueber den Reiter Schaubild' : 'ueber MQTT';
}

/** Wo die Sperre einer laufenden Bildserie liegt (je Kamera, Zwischenspeicher). */
function cam_clip_sperre($id)
{
    return cam_paths()['tmp'] . '/clip' . cam_sx($id) . '.lock';
}

/** Der Minutentakt bin/cam_cron.php: installiert unter bin/plugins/<ordner>/, im Archiv unter bin/. '' = keiner. */
function cam_cron_pfad()
{
    $p = cam_paths();
    $kand = array();
    if ($p['lbhome'] !== '') {
        $kand[] = $p['lbhome'] . '/bin/plugins/' . $p['ordner'] . '/cam_cron.php';
    }
    $kand[] = dirname(dirname(__DIR__)) . '/bin/cam_cron.php';
    foreach ($kand as $k) {
        if (is_file($k)) {
            return $k;
        }
    }
    return '';
}

/**
 * Ein Argument fuer die Schale anfuehren, Byte fuer Byte: fuer Themen, Werte und Texte, nicht fuer Pfade.
 * Bis 1.9.34 stand hier escapeshellarg(). Es verwirft unter PHP 7.4 jedes Byte, das im LC_CTYPE kein gueltiges Zeichen ist; Apache startet mit LANG=C, eine
 * Befehlsbruecke ohne LANG: aus "Kueche" mit Umlaut wurde "Kche", ohne Fehler (am Geraet gemessen 01.11.2026). setlocale() fehlt, wo keine UTF-8-Locale
 * erzeugt ist, und aendert basename() und PCRE. Einfache Anfuehrungszeichen sind fuer sh und dash byte-erhaltend; ein Nullbyte kann kein Argument tragen.
 */
function cam_shell_arg($s)
{
    return "'" . str_replace("'", "'\\''", str_replace("\0", '', (string) $s)) . "'";
}

/**
 * Eine Aufnahme ueber die Befehlsbruecke starten - ABGEKOPPELT (E-E3, N4).
 *
 * Synchron, im Dienst, nur die Pruefungen: Art, Kamera eingerichtet (eine
 * Adresse steht), Anlass ^[a-z0-9]{1,20}$, bei einer Bildserie: laeuft fuer
 * diese Kamera schon eine (Sperre <tmp>/clip<n>.lock, flock LOCK_NB), dann
 * die Mindestpause ueber cam_pause_nehmen() - dieselbe Sperrdatei wie cam.php
 * und e.php, die Pause gilt also fuer ALLE Wege (E-E4). Danach startet
 * "cam_cron.php --aufnahme foto|clip <kamera> <anlass> <quelle>" als
 * abgekoppelter Kindprozess wie marstek_haus_abnehmer_starten() (Marstek
 * 1.1.28): alle Deskriptoren ueber 2 geschlossen - die Roehren zu
 * mosquitto_sub und jede Sperre des Dienstes erbt die Aufnahme nicht
 * (Gedaechtnis sperre-vererbt-sich-an-kinder).
 *
 * Warum nicht synchron: die Bruecke ruft tun() im Dauerdienst nacheinander.
 * cam_snapshot() kann im schlechten Fall ueber 200 s dauern (Abruf mit Suche
 * nach dem Weg, KI 25 s, zwei Webhooks), cam_clip() bis 60 s plus KI - der
 * Waechter hielte den Dienst ab 180 s fuer haengend, und jedes Klingelfoto
 * laege hinter einer Bildserie. Rueckgabe array('ok', 'grund'); ok heisst
 * "Aufnahme gestartet" (Quittung 'uebergeben'), das Ergebnis steht im
 * Protokoll und kommt ueber MQTT (sofort, A10).
 */
function cam_aufnahme_starten($art, $kamera, $anlass, $quelle = 'mqtt')
{
    $kamera = (int) $kamera;
    if ($art !== 'foto' && $art !== 'clip') {
        return array('ok' => false, 'grund' => 'Art unbekannt');
    }
    if ($kamera < 1 || $kamera > CAM_MAX || !in_array($kamera, cam_kameras(), true) || !cam_hat_quelle($kamera)) {
        return array('ok' => false, 'grund' => 'Kamera ' . $kamera . ' nicht eingerichtet');
    }
    if (!is_string($anlass) || !preg_match('/^[a-z0-9]{1,20}\z/', $anlass)) {
        return array('ok' => false, 'grund' => 'Anlass ungueltig');
    }
    if (!preg_match('/^[a-z]{1,10}\z/', (string) $quelle)) {
        return array('ok' => false, 'grund' => 'Quelle ungueltig');
    }
    if ($art === 'clip') {
        $p = cam_paths();
        if (!is_dir($p['tmp'])) {
            @mkdir($p['tmp'], 0775, true);
        }
        $fh = @fopen(cam_clip_sperre($kamera), 'ce');
        if ($fh !== false) {
            if (!flock($fh, LOCK_EX | LOCK_NB)) {
                fclose($fh);
                return array('ok' => false, 'grund' => 'Bildserie laeuft');
            }
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
    $rest = cam_pause_nehmen($kamera);
    if ($rest > 0) {
        cam_log('Aufnahme ' . cam_aufnahme_weg($quelle) . ' abgelehnt: Mindestpause, noch ' . (int) $rest . ' s (Kamera ' . $kamera . ')');
        return array('ok' => false, 'grund' => 'Mindestpause, noch ' . (int) $rest . ' s');
    }
    $skript = cam_cron_pfad();
    if ($skript === '') {
        return array('ok' => false, 'grund' => 'cam_cron.php nicht gefunden');
    }
    $php = cam_php_cli();
    $befehl = 'for f in /proc/$$/fd/*; do n=${f##*/}; [ "$n" -gt 2 ] 2>/dev/null && eval "exec $n>&-"; done; '
            . 'exec ' . escapeshellarg($php) . ' ' . escapeshellarg($skript) . ' --aufnahme '
            . escapeshellarg($art) . ' ' . (int) $kamera . ' ' . cam_shell_arg($anlass) . ' ' . cam_shell_arg((string) $quelle);
    $voll = 'bash -c ' . cam_shell_arg($befehl) . ' </dev/null >/dev/null 2>&1 &';
    $aus = array();
    $rc = 1;
    @exec($voll, $aus, $rc);
    if ($rc !== 0) {
        cam_log('Aufnahme ' . cam_aufnahme_weg($quelle) . ' liess sich nicht starten (' . $art . ', Kamera ' . $kamera . ', rc ' . (int) $rc . ')');
        return array('ok' => false, 'grund' => 'Start fehlgeschlagen');
    }
    cam_log('Aufnahme ' . cam_aufnahme_weg($quelle) . ($quelle === 'mqtt' ? ' (Befehlsbruecke)' : '') . ' uebergeben: ' . ($art === 'clip' ? 'Bildserie' : 'Bild')
        . ', ' . cam_kname($kamera) . ', Anlass ' . $anlass);
    return array('ok' => true, 'grund' => '');
}

/**
 * Die abgekoppelte Aufnahme selbst (cam_cron.php --aufnahme <art> <kamera>
 * <anlass> <quelle>). Argumente streng geprueft (sonst 2). Waehrend einer
 * Aktualisierung wird nichts aufgenommen (Protokollzeile, 0). Eine Bildserie
 * haelt ihre Sperre (fopen 'ce', close-on-exec) bis zum Ende; ist sie belegt,
 * laeuft schon eine - Protokollzeile, 0. Die Mindestpause ist im Dienst schon
 * genommen und wird hier nicht noch einmal genommen. Rueckgabe Exitcode.
 */
function cam_aufnahme_lauf(array $args)
{
    $art = isset($args[0]) ? (string) $args[0] : '';
    $kroh = isset($args[1]) ? (string) $args[1] : '';
    $anlass = isset($args[2]) ? (string) $args[2] : '';
    $quelle = isset($args[3]) ? (string) $args[3] : '';
    if (($art !== 'foto' && $art !== 'clip') || !preg_match('/^[1-4]\z/', $kroh)
        || !preg_match('/^[a-z0-9]{1,20}\z/', $anlass) || !in_array($quelle, array('mqtt', 'schaubild'), true)) {
        fwrite(STDERR, "cam_cron.php --aufnahme: Aufruf ungueltig (foto|clip, Kamera 1-4, Anlass a-z0-9, Quelle mqtt|schaubild)\n");
        return 2;
    }
    $kamera = (int) $kroh;
    if (cam_upgrade_laeuft()) {
        cam_log('Aufnahme ' . cam_aufnahme_weg($quelle) . ' ausgelassen: die Aktualisierung laeuft (' . $art . ', Kamera ' . $kamera . ').');
        return 0;
    }
    if (!in_array($kamera, cam_kameras(), true)) {
        cam_log('Aufnahme ' . cam_aufnahme_weg($quelle) . ' ausgelassen: Kamera ' . $kamera . ' ist nicht eingerichtet.');
        return 0;
    }
    $p = cam_paths();
    if (!is_dir($p['tmp'])) {
        @mkdir($p['tmp'], 0775, true);
    }
    $fh = null;
    if ($art === 'clip') {
        $fh = @fopen(cam_clip_sperre($kamera), 'ce');
        if ($fh !== false && !flock($fh, LOCK_EX | LOCK_NB)) {
            fclose($fh);
            cam_log('Bildserie ' . cam_aufnahme_weg($quelle) . ' ausgelassen: fuer ' . cam_kname($kamera) . ' laeuft schon eine.');
            return 0;
        }
    }
    if ($art === 'clip') {
        list($ok, $info) = cam_clip($anlass, $kamera);
    } else {
        list($ok, $info) = cam_snapshot($anlass, $kamera);
    }
    cam_log(($art === 'clip' ? 'Bildserie' : 'Bild') . ' ' . cam_aufnahme_weg($quelle) . ($quelle === 'mqtt' ? ' (Befehlsbruecke)' : '') . ': OK=' . (int) $ok . ' '
        . $info . ' (Kamera ' . $kamera . ', Anlass ' . $anlass . ')');
    if (is_resource($fh)) {
        flock($fh, LOCK_UN);
        fclose($fh);
    }
    return 0;
}

/* ---------------- Befehlsbruecke (Entscheidung 2, E-E1 bis E-E5) ----------------
 * Stammfassung byte-gleich unter bin/befehlsbruecke.php und .sh; linieneigen ist nur
 * bin/befehle_zuordnung.php. Der Waechter laeuft im Minutentakt (cam_cron.php, vor Zeitraffer,
 * Bereinigung und Erreichbarkeit); der Dienst selbst ist ereignisgetrieben. */

/**
 * Die Befehlsbruecke als Bibliothek laden (BB_NUR_LADEN; Bauart
 * fer_bruecke_laden(), Ferien 1.2.28). Installiert liegt sie unter
 * bin/plugins/<ordner>/, in einem Archiv unter bin/ neben webfrontend/.
 * Rueckgabe true, wenn bb_waechter() danach da ist.
 */
function cam_bruecke_laden()
{
    if (function_exists('bb_waechter')) {
        return true;
    }
    $p = cam_paths();
    $kand = array();
    if ($p['lbhome'] !== '') {
        $kand[] = $p['lbhome'] . '/bin/plugins/' . $p['ordner'] . '/befehlsbruecke.php';
    }
    $kand[] = dirname(dirname(__DIR__)) . '/bin/befehlsbruecke.php';
    foreach ($kand as $k) {
        if (is_file($k)) {
            if (!defined('BB_NUR_LADEN')) {
                define('BB_NUR_LADEN', true);
            }
            require_once $k;
            return function_exists('bb_waechter');
        }
    }
    return false;
}

/** Die Befehlsliste der Bruecke (bb_liste(): EINE Quelle fuer Reiter und Vorlage). array(Liste|null, Fehlertext). */
function cam_bruecke_liste()
{
    if (!cam_bruecke_laden()) {
        return array(null, cam_t('BEFEHL.T_NICHT_DA'));
    }
    list($z, $fehler) = bb_zuordnung_laden();
    if ($z === null) {
        return array(null, $fehler);
    }
    $GLOBALS['bb_zuordnung'] = $z;
    list($fehl) = bb_zuordnung_pruefen($z);
    if ($fehl) {
        return array(null, $fehl[0]);
    }
    return array(bb_liste($z, bb_einstellungen($z)), '');
}

/**
 * Die Bruecke sofort schalten - nach dem Speichern im Reiter MQTT und nach dem
 * Zurueckspielen einer Sicherung (Bauart fer_bruecke_schalten()). Soll sie
 * laufen (befehle_mqtt_ein UND mqtt_enabled): befehlsbruecke.sh start; sonst,
 * wenn sie laeuft: stop. Rueckgabe array(rc oder null = nichts zu tun,
 * 'start'|'stop'|'', Ausgabe).
 */
function cam_bruecke_schalten(array $cfg)
{
    if (!cam_bruecke_laden()) {
        return array(1, '', cam_t('BEFEHL.T_NICHT_DA'));
    }
    $p = bb_pfade();
    if (!$p) {
        return array(1, '', cam_t('BEFEHL.T_KEINE_WURZEL'));
    }
    if (!empty($cfg['befehle_mqtt_ein']) && !empty($cfg['mqtt_enabled'])) {
        list($rc, $aus) = bb_sh($p, 'start');
        return array($rc, 'start', $aus);
    }
    if (!bb_dienste()) {
        return array(null, '', '');
    }
    list($rc, $aus) = bb_sh($p, 'stop');
    return array($rc, 'stop', $aus);
}

/** Meldungen fuer die Oberflaeche nach cam_bruecke_schalten(): array(ok-Meldungen, Fehlermeldungen), maskiert. */
function cam_bruecke_meldungen(array $r)
{
    list($rc, $art, $aus) = $r;
    if ($art === 'start') {
        return $rc === 0 ? array(array(cam_t('BEFEHL.M_EIN') . ' ' . cam_e($aus)), array())
                         : array(array(), array(sprintf(cam_t('BEFEHL.M_START_FEHL'), cam_e($aus))));
    }
    if ($art === 'stop') {
        return $rc === 0 ? array(array(cam_t('BEFEHL.M_AUS')), array())
                         : array(array(), array(sprintf(cam_t('BEFEHL.M_STOP_FEHL'), cam_e($aus))));
    }
    if ($rc !== null && $rc !== 0) {
        return array(array(), array(sprintf(cam_t('BEFEHL.M_START_FEHL'), cam_e($aus))));
    }
    return array(array(), array());
}

/**
 * Lage der Befehlsbruecke fuer den Reiter Test (Bauart fer_bruecke_lage()):
 * Dienst laeuft (argumentweise), zustand.json juenger als 180 s, Abo steht.
 * Rueckgabe array(true|false|null, Text) - null heisst "aus" (Haken) und
 * zaehlt nicht als bestanden.
 */
function cam_bruecke_lage()
{
    if (!cam_bruecke_laden()) {
        return array(false, cam_t('BEFEHL.T_NICHT_DA'));
    }
    if (!bb_pfade()) {
        return array(null, cam_t('BEFEHL.T_KEINE_WURZEL'));
    }
    list($soll, $grund) = bb_soll_ermitteln();
    if ($soll === 1) {
        return array(null, cam_t('BEFEHL.T_AUS'));
    }
    if ($soll !== 0) {
        return array(false, sprintf(cam_t('BEFEHL.T_DEFEKT'), cam_e($grund)));
    }
    $zu = bb_zustand_lesen();
    $pids = bb_dienste();
    $alter = (is_array($zu) && isset($zu['ts'])) ? abs(time() - (int) $zu['ts']) : null;
    if ($pids && $alter !== null && $alter <= BB_WACHE_GRENZE && !empty($zu['abo'])) {
        $zl = (isset($zu['zaehler']) && is_array($zu['zaehler'])) ? $zu['zaehler'] : array();
        $txt = sprintf(cam_t('BEFEHL.T_LAEUFT'), cam_e(implode(' ', $pids)),
            cam_e(is_string($zu['abo']) ? $zu['abo'] : ''),
            isset($zl['angenommen']) ? (int) $zl['angenommen'] : 0, isset($zl['abgelehnt']) ? (int) $zl['abgelehnt'] : 0);
        $lz = (isset($zu['letzter']) && is_array($zu['letzter'])) ? $zu['letzter'] : null;
        if ($lz !== null && isset($lz['name'])) {
            $txt .= ' ' . sprintf(cam_t('BEFEHL.T_LETZTER'), cam_e((string) $lz['name']),
                cam_e(isset($lz['ergebnis']) ? (string) $lz['ergebnis'] : '-'),
                isset($lz['zeit']) ? abs(time() - (int) $lz['zeit']) : 0);
        } else {
            $txt .= ' ' . cam_t('BEFEHL.T_KEINER');
        }
        return array(true, $txt);
    }
    $wie = !$pids ? 'kein Dienst' : ($alter === null ? 'kein Zustand' : ($alter > BB_WACHE_GRENZE
        ? 'Zustand ' . $alter . ' s alt' : 'ohne Abo' . (is_array($zu) && !empty($zu['fehler']) ? ': ' . $zu['fehler'] : '')));
    return array(false, sprintf(cam_t('BEFEHL.T_STEHT'), cam_e($wie)));
}

/**
 * Die Befehle der Vorlage VQ_actikamera.xml (E-E20, N11): je Kamera dieselben
 * vier Befehle wie bis 1.9.31 (ACTI_Bild_Klingel, ACTI_Bild_Tuer,
 * ACTI_Bild_Bewegung, ACTI_Bildserie_Klingel, ab Kamera 2 mit Kennziffer) -
 * jetzt "publish <praefix>/befehl/foto klingel" usw. an den UDP-Eingang des
 * Gateways. Die Themen kommen aus bb_liste() (foto, clip, foto/{kamera},
 * clip/{kamera}); laesst sich die Bruecke nicht laden, aus derselben Regel
 * (<praefix>/befehl/<art>[/<kamera>]). bb_vorlage() der Stammfassung schriebe
 * 11 allgemeine Befehle und fuer Kamera 2-4 nur Kommentare.
 */
function cam_bruecke_vorlagenbefehle()
{
    $cfg = cam_config();
    $w = cam_mqtt_praefix($cfg);
    $themen = array('foto' => $w . '/befehl/foto', 'clip' => $w . '/befehl/clip',
                    'foto/{kamera}' => $w . '/befehl/foto/{kamera}', 'clip/{kamera}' => $w . '/befehl/clip/{kamera}');
    list($l) = cam_bruecke_liste();
    if (is_array($l)) {
        foreach ($l['befehle'] as $b) {
            if (isset($themen[$b['name']])) {
                $themen[$b['name']] = $b['thema'];
            }
        }
    }
    $vorlagen = array(
        array('Bild_Klingel',      'LOX.VO_KLINGEL',  'foto', 'klingel'),
        array('Bild_Tuer',         'LOX.VO_TUER',     'foto', 'tuer'),
        array('Bild_Bewegung',     'LOX.VO_BEWEGUNG', 'foto', 'bewegung'),
        array('Bildserie_Klingel', 'LOX.VO_CLIP',     'clip', 'klingel'),
    );
    $mehrere = count(cam_kameras()) > 1;
    $cmds = array();
    foreach (cam_kameras() as $id) {
        $sx = cam_sx($id);
        foreach ($vorlagen as $v) {
            $thema = $id > 1 ? str_replace('{kamera}', (string) $id, $themen[$v[2] . '/{kamera}']) : $themen[$v[2]];
            $cmds[] = array(
                'title'   => 'ACTI_' . $v[0] . $sx,
                'comment' => cam_kommentar(cam_t($v[1]) . ' (MQTT)', $mehrere ? ' [' . cam_kname($id) . ']' : ''),
                'hint'    => cam_t($v[1]) . ' (MQTT, ' . cam_t('BEFEHL.NIE_RETAIN') . ')' . ($mehrere ? ' [' . cam_kname($id) . ']' : ''),
                'on'      => 'publish ' . $thema . ' ' . $v[3],
                'kamera'  => $id,
                'art'     => $v[0],
            );
        }
    }
    return $cmds;
}

/* ---------------- Zurueckspielen/Speichern mit MQTT-Folgen (A1) ---------------- */

/**
 * Nach einem Speichern, das mqtt_enabled oder mqtt_topic aendern kann (Reiter
 * MQTT UND seit 1.9.32 das Zurueckspielen einer Sicherung, A1): beim
 * Praefixwechsel oder beim Abschalten die zurueckbehaltenen Themen unter dem
 * BISHERIGEN Praefix leeren und beim Broker nachlesen, die Abo-Datei des
 * Gateways nachziehen und unter dem jetzigen Praefix einmal den vollen Satz
 * senden. Bis 1.9.31 tat das nur der Reiter MQTT; nach dem Zurueckspielen
 * blieben die Themen unter dem alten Praefix fuer immer im Broker.
 * Rueckgabe array(Meldung (maskiert) oder '', rot ja/nein).
 */
function cam_mqtt_nach_speichern($alt_ein, $alt_praefix)
{
    $c = cam_config();
    $neu = cam_mqtt_praefix($c);
    $alt_praefix = (string) $alt_praefix;
    $wechsel = ($neu !== $alt_praefix);
    $note = '';
    $rot = false;
    if ($alt_ein && ($wechsel || empty($c['mqtt_enabled']))) {
        $l = cam_mqtt_leeren_lauf($alt_praefix, null, 3, 500000);
        $zeilen = array();
        foreach ($l['zeilen'] as $z) {
            $zeilen[] = cam_e(preg_replace('/^<[A-Z]+> /', '', $z));
        }
        $note = sprintf(cam_t($wechsel ? 'MQTT.M_LEEREN_WECHSEL' : 'MQTT.M_LEEREN_AUS'),
                        cam_e($alt_praefix), cam_e($neu)) . ' ' . implode(' ', $zeilen);
        $rot = ((int) $l['rc'] !== 0);
        cam_log('MQTT: ' . ($wechsel ? 'Praefix ' . $alt_praefix . ' -> ' . $neu : 'ausgeschaltet')
            . ', Themen unter ' . $alt_praefix . '/ geleert: ' . implode(' ', $l['zeilen']));
    }
    // Die Abo-Datei des Gateways auf das Praefix nachziehen (M7).
    cam_mqtt_abo_datei(true);
    // Unter dem jetzigen Praefix einmal den vollen Satz senden.
    cam_mqtt_zustand(true);
    return array($note, $rot);
}

/* ---------------- Protokoll und cron.err (A3, E5) ---------------- */

/** Die Fehlerausgabe des Minutentakts (cron.01min: REPLACELBPLOGDIR/cron.err) - neben cam.log. */
function cam_cron_err_pfad()
{
    return dirname(cam_paths()['log']) . '/cron.err';
}

/**
 * Die letzten $n Zeilen einer Datei, ohne sie ganz zu lesen (Bauart Docker
 * D21): hoechstens die letzten 64 kB. Rueckgabe array() ohne Datei.
 */
function cam_datei_ende($datei, $n)
{
    clearstatcache(true, $datei);
    if (!is_file($datei) || !is_readable($datei)) {
        return array();
    }
    $gr = (int) @filesize($datei);
    $fh = @fopen($datei, 'rb');
    if ($fh === false) {
        return array();
    }
    if ($gr > 65536) {
        fseek($fh, -65536, SEEK_END);
    }
    $roh = (string) stream_get_contents($fh);
    fclose($fh);
    $zeilen = preg_split('/\r?\n/', rtrim($roh, "\r\n"));
    if ($gr > 65536) {
        array_shift($zeilen);   // die erste ist angeschnitten
    }
    if ($zeilen === array('')) {
        return array();
    }
    return array_slice($zeilen, -max(1, (int) $n));
}

/**
 * "Protokoll leeren" (A3): cam.log UND cron.err auf 0 Byte - nie loeschen (die
 * Logwartung und der Minutentakt erwarten die Dateien). Rueckgabe array(alle
 * geleert ja/nein, Liste der nicht geleerten).
 */
function cam_protokoll_leeren()
{
    $nicht = array();
    foreach (array(cam_paths()['log'], cam_cron_err_pfad()) as $f) {
        if (!is_dir(dirname($f))) {
            @mkdir(dirname($f), 0775, true);
        }
        $fh = @fopen($f, 'c');
        if ($fh === false || !@ftruncate($fh, 0)) {
            $nicht[] = basename($f);
        }
        if ($fh !== false) {
            fclose($fh);
        }
    }
    return array(!$nicht, $nicht);
}

/* ---------------- Zeitraffer im Archiv (A9, E3; E-E15) und Livebild-Reste (A6, N15) ---------------- */

function cam_schaubild_index_datei($id) { return cam_paths()['tmp'] . '/schaubild_index_' . (int) $id . '.json'; }

/**
 * Verzeichnis des Archivs einer Kamera auf der RAM-Disk: Aufnahmen der letzten sieben Tage, Anzahl und Groesse.
 * Es gilt, solange sich die drei Ordner nicht geaendert haben, hoechstens 15 Minuten.
 */
function cam_schaubild_index($id)
{
    $f = cam_schaubild_index_datei($id);
    $ab = strtotime('today -6 days');
    $jetzt = time();
    clearstatcache();
    $mt = array();
    foreach (array('bilder', 'clips', 'timelapse') as $wo) { $mt[] = (int) @filemtime(cam_ordner($id, $wo)); }
    $x = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    if (is_array($x) && isset($x['v'], $x['ab'], $x['mt'], $x['stand'], $x['liste'], $x['zahl'], $x['bytes']) && $x['v'] === 1 && $x['ab'] === $ab && $x['mt'] === $mt
        && abs($jetzt - (int) $x['stand']) <= (empty($x['kurz']) ? 900 : 5)) {
        return $x;
    }
    /* Kurz gilt es, wenn sich in dieser Sekunde noch etwas aendern kann oder eine Bildserie laeuft: deren Bilder aendern nur ihren eigenen Ordner. */
    $x = array('v' => 1, 'ab' => $ab, 'mt' => $mt, 'stand' => $jetzt, 'kurz' => max($mt) >= $jetzt - 1, 'liste' => array(), 'zahl' => array('bilder' => 0, 'clips' => 0, 'timelapse' => 0, 'dateien' => 0), 'bytes' => 0);
    foreach (array('bilder' => '/^(\d{8})_(\d{6})-\d{3}_([a-z0-9]*)\.jpg\z/i', 'clips' => '/^(\d{8})_(\d{6})_([a-z0-9]*)\z/i', 'timelapse' => '') as $wo => $muster) {
        $d = cam_ordner($id, $wo);
        foreach (is_dir($d) ? (array) @scandir($d) : array() as $n) {
            $n = (string) $n;
            if ($n === '' || $n[0] === '.') { continue; }
            $serie = $wo === 'clips';
            if ($serie ? !is_dir($d . '/' . $n) : substr($n, -4) !== '.jpg') { continue; }
            $x['zahl'][$wo]++;
            foreach ($serie ? (glob($d . '/' . $n . '/*.jpg') ?: array()) : array($d . '/' . $n) as $datei) {
                $x['zahl']['dateien']++;
                $x['bytes'] += (int) @filesize($datei);
            }
            if ($muster === '' || preg_match($muster, $n, $m) !== 1) { continue; }
            $ts = strtotime($m[1] . 'T' . $m[2]);
            if ($ts === false || $ts < $ab) { continue; }
            $bis = $serie ? min($ts + 120, max($ts, (int) @filemtime($d . '/' . $n))) : $ts;
            if ($serie && abs($jetzt - $ts) < 180) { $x['kurz'] = true; }
            $x['liste'][] = array('ts' => $ts, 'bis' => $bis, 'anlass' => strtolower($m[3]), 'serie' => $serie, 'datei' => $n);
        }
    }
    if (!is_dir(dirname($f))) { @mkdir(dirname($f), 0775, true); }
    cam_schreibe_unteilbar($f, json_encode($x));
    return $x;
}

/** Anteil der letzten 48 Stunden, in dem die Kamera geantwortet hat, aus den gemerkten Wechseln; null ohne Messung. */
function cam_verfuegbarkeit_48h($id)
{
    $b = cam_betrieb($id);
    $takt = max(0, (int) cam_config()['pruef_minuten']);
    $w = isset($b['wechsel']) && is_array($b['wechsel']) ? array_values(array_filter($b['wechsel'], function ($x) { return is_array($x) && count($x) === 2; })) : array();
    $geprueft = strtotime((string) $b['geprueft']);
    if ($takt === 0 || !$w || $geprueft === false) { return null; }
    $jetzt = time();
    $ende = abs($jetzt - $geprueft) <= 3 * $takt * 60 ? $jetzt : min($jetzt, $geprueft);
    $von = max($jetzt - 172800, (int) $w[0][0]);
    if ($ende - $von < 600) { return null; }
    $da = 0;
    foreach ($w as $i => $x) {
        if ((int) $x[1] === 1) { $da += max(0, min($ende, isset($w[$i + 1]) ? (int) $w[$i + 1][0] : $ende) - max($von, (int) $x[0])); }
    }
    return array('prozent' => floor(1000 * $da / ($ende - $von)) / 10, 'stunden' => max(1, (int) round(($ende - $von) / 3600)));
}

/** Je Kamera die neueste Aufnahme jeder Art auf dem Weg der Oberflaeche suchen: array(gefundene, nicht lesbare Namen). */
function cam_medien_pruefen()
{
    $gut = 0;
    $schlecht = array();
    foreach (cam_kameras() as $id) {
        foreach (array('bild' => array('bilder', '/*.jpg'), 'serie' => array('clips', '/*/[0-9][0-9][0-9].jpg'), 'zeitraffer' => array('timelapse', '/*.jpg')) as $art => $wo) {
            foreach (array_reverse(glob(cam_ordner($id, $wo[0]) . $wo[1]) ?: array()) as $f) {
                $name = basename($art === 'serie' ? dirname($f) : $f);
                if (!cam_archivname($art, $name)) { continue; }
                $g = cam_archivdatei($art, $name, (int) basename($f), $id);
                if ($g !== '' && @file_get_contents($g, false, null, 0, 2) === "\xff\xd8") { $gut++; } else { $schlecht[] = $wo[0] . cam_sx($id) . '/' . $name . ($art === 'serie' ? '/' . basename($f) : ''); }
                break;
            }
        }
    }
    return array($gut, $schlecht);
}

function cam_zeitraffer_fertig($id, $tag, $soll_min)
{
    $f = cam_ordner($id, 'timelapse') . '/' . $tag . '.jpg';
    clearstatcache(true, $f);
    $soll = strtotime($tag . sprintf(' %02d:%02d:00', intdiv($soll_min, 60), $soll_min % 60));
    return is_file($f) && ((int) @filemtime($f) >= (int) $soll || cam_zeitraffer_versuche($id, $tag)[2] === (int) $soll_min);
}

/** Versuche des Tages: array(Anzahl, Zeitpunkt des letzten, Sollminute eines gelungenen oder -1). Mit $neu wird gesetzt. */
function cam_zeitraffer_versuche($id, $tag, $neu = null, $gelungen = -1)
{
    $f = cam_paths()['tmp'] . '/timelapse_am' . cam_sx($id) . '.txt';
    if ($neu !== null) {
        @file_put_contents($f, $tag . ' ' . (int) $neu . ' ' . time() . ' ' . (int) $gelungen, LOCK_EX);
        return array((int) $neu, time(), (int) $gelungen);
    }
    $t = is_file($f) ? explode(' ', trim((string) @file_get_contents($f))) : array('');
    if ($t[0] !== $tag) { return array(0, 0, -1); }
    return array(isset($t[1]) ? (int) $t[1] : 1, isset($t[2]) ? (int) $t[2] : 0, isset($t[3]) ? (int) $t[3] : -1);
}

/** Wo das Zeitraffer-Video einer Kamera liegt: im Archiv, Ordner timelapse<n>. */
function cam_zeitraffer_pfad($id)
{
    return cam_ordner($id, 'timelapse') . '/zeitraffer.mp4';
}

/** Das Zeitraffer-Video fuer cam.php?video=1 - der Pfad, wenn es eines gibt, sonst ''. */
function cam_datei_ausliefern($f, $typ, $cache)
{
    clearstatcache(true, $f);
    $h = is_string($f) && $f !== '' ? @fopen($f, 'rb') : false;
    if ($h === false) { return false; }
    $gross = (int) fstat($h)['size'];
    $von = 0;
    $bis = $gross - 1;
    header('Content-Type: ' . $typ);
    header('Cache-Control: ' . $cache);
    header('X-Content-Type-Options: nosniff');
    header('Accept-Ranges: bytes');
    $r = isset($_SERVER['HTTP_RANGE']) && is_string($_SERVER['HTTP_RANGE']) && !isset($_SERVER['HTTP_IF_RANGE']) ? trim($_SERVER['HTTP_RANGE']) : '';
    if (preg_match('/^bytes=(\d{0,15})-(\d{0,15})\z/', $r, $m) === 1 && ($m[1] !== '' || $m[2] !== '') && ($m[1] === '' || $m[2] === '' || (int) $m[2] >= (int) $m[1])) {
        if ($m[1] === '') {
            $von = (int) $m[2] === 0 ? $gross : max(0, $gross - (int) $m[2]);
        } else {
            $von = (int) $m[1];
            if ($m[2] !== '') { $bis = min($bis, (int) $m[2]); }
        }
        if ($von > $bis) {
            fclose($h);
            http_response_code(416);
            header('Content-Range: bytes */' . $gross);
            header('Content-Length: 0');
            return true;
        }
        http_response_code(206);
        header('Content-Range: bytes ' . $von . '-' . $bis . '/' . $gross);
    }
    header('Content-Length: ' . ($bis - $von + 1));
    while (ob_get_level() > 0) { @ob_end_clean(); }
    fseek($h, $von);
    for ($rest = $bis - $von + 1; $rest > 0 && !feof($h) && !connection_aborted(); $rest -= strlen($s)) {
        $s = (string) fread($h, min(65536, $rest));
        if ($s === '') { break; }
        echo $s;
        flush();
    }
    fclose($h);
    return true;
}

function cam_zeitraffer_video($id)
{
    $f = cam_zeitraffer_pfad($id);
    clearstatcache(true, $f);
    return (is_file($f) && (int) @filesize($f) > 0) ? $f : '';
}

/**
 * Reste des Livebilds (N15): die ffconcat-Datei des RTSP-Wegs loescht
 * cam_stream.php nach dem ersten Bild und beim Ende. Beendet Apache den
 * Arbeiter hart, bleibt sie liegen - der Minutentakt raeumt Dateien
 * livebild.*.ffconcat, die aelter als 15 Minuten sind (stream_maxsec <= 900 s).
 * Rueckgabe: Zahl der entfernten Dateien.
 */
function cam_livebild_reste()
{
    $n = 0;
    foreach (glob(cam_paths()['datadir'] . '/livebild.*.ffconcat') ?: array() as $f) {
        $m = (int) @filemtime($f);
        if ($m > 0 && abs(time() - $m) > 900 && @unlink($f)) {
            $n++;
        }
    }
    if ($n > 0) {
        cam_log('Livebild: ' . $n . ' liegengebliebene Uebergabedatei(en) entfernt (aelter als 15 Minuten).');
    }
    return $n;
}

/* ---------------- Ansichten fuer den Reiter Test (N7; E-E17) ---------------- */

/**
 * Die Auskunft der System-Schnittstelle als Klartext - EINE Stelle fuer
 * cam.php?sys=1 (Aktionstoken, Altlinks) und index.php?ansicht=sys
 * (angemeldet, ohne Token in der Adresse).
 */
function cam_ansicht_sys($id)
{
    $o = "AUSKUNFT DER SYSTEM-SCHNITTSTELLE  /cgi-bin/cmd/system\n";
    $o .= str_repeat('-', 78) . "\n";
    /* GET_STREAM fragt die Auskunft seit 1.9.33 nicht mehr ab: die Kamera
       antwortet darauf mit dem MJPEG-Strom selbst (gemessen 26.10.2026: 24 s
       und ein abgeschnittener Bilderstrom statt einer Zeile). */
    $o .= sprintf("%-22s %s\n", 'GET_STREAM', '(nicht abgefragt - liefert den MJPEG-Strom selbst, keine Adresse)');
    foreach (array('GET_MODEL', 'GET_FIRMWARE_VERSION', 'GET_MAC',
                   'VIDEO_RESOLUTION', 'CHANNEL_ENABLE') as $ac_b) {
        list($ac_a, $ac_c, $ac_e2) = cam_system($ac_b, $id);
        $ac_t = $ac_a === false ? ('FEHLER: ' . $ac_e2) : trim(cam_geheim_tilgen(cam_maske((string) $ac_a)));
        if (strlen($ac_t) > 400) { $ac_t = substr($ac_t, 0, 400) . ' …'; }
        $o .= sprintf("%-22s HTTP %-4d %s\n", $ac_b, $ac_c, str_replace(array("\r", "\n"), ' ', $ac_t));
    }
    $o .= str_repeat('-', 78) . "\n";
    $ac_ff = cam_ffmpeg();
    $o .= 'ffmpeg: ' . ($ac_ff !== '' ? $ac_ff : 'nicht vorhanden') . "\n";
    $o .= 'Kamerastrom: ' . cam_maske(cam_mjpeg_url($id)) . "\n";
    $o .= 'RTSP-Adresse: ' . (cam_rtsp_maske(cam_rtsp_url(false, $id)) ?: 'nicht ermittelbar') . "\n";
    return $o;
}

/** Die Diagnose als Klartext - EINE Stelle fuer cam.php?diag=1 und index.php?ansicht=diag. */
function cam_ansicht_diag($id)
{
    $d_cfg = cam_kcfg($id);
    $o = 'DIAGNOSE - ' . cam_kname($id) . "\n";
    $o .= 'Gebaute URL: ' . cam_maske(cam_url('SNAPSHOT', true, $id)) . "\n";
    $o .= 'Benutzer:    "' . $d_cfg['user'] . '" (' . strlen($d_cfg['user']) . " Zeichen)\n";
    $o .= 'Passwort:    ' . strlen($d_cfg['pass']) . ' Zeichen'
       . ($d_cfg['pass'] !== '' ? ', beginnt mit "' . substr($d_cfg['pass'], 0, 1) . '", endet auf "'
         . substr($d_cfg['pass'], -1) . '"' : ' - LEER!') . "\n";
    $o .= "\nVergleichen Sie diese Angaben mit einer nachweislich funktionierenden URL\n"
       . "(z. B. aus einer bestehenden Kamera-Einbindung). Weichen Benutzer oder Laenge ab,\n"
       . "ist das die Ursache - dann die vollstaendige URL in den Einstellungen hinterlegen.\n";
    $o .= str_repeat('-', 100) . "\n";
    foreach (cam_diag($id) as $z) {
        $o .= sprintf("%-4s HTTP %-4s %5s ms  %-9s %-42s %s\n",
            $z['ok'] ? 'OK' : '--', $z['http'], $z['ms'], $z['auth'],
            substr(cam_maske($z['befehl']), 0, 42), str_replace(array("\r", "\n"), ' ', cam_geheim_tilgen(cam_maske($z['antwort']))));
    }
    $o .= "\nEine Zeile mit OK zeigt den Weg, der funktioniert - er wird automatisch gemerkt.\n";
    return $o;
}

/* Der Escape-Helfer gehoert in die Bibliothek, nicht in
 * index.php: sonst steht er dem Endpunkt und jedem weiteren
 * Aufrufer nicht zur Verfuegung (Hausform, REGELN_2). */
function ac_e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

/* ---------------- Statusmeldungen an SignalBot (1.9.48, gemeinsames Modul meldung.php) ----------------
 *
 * Auftrag des Hausherrn 23.11.2026, Entscheidungen 23.11.2026 ("haus/meldung (Empfehlung)", "Wie empfohlen"): dieselben
 * Anlaesse wie die Ansage, eigener Haken je Anlass, ab Werk aus; Sperre, Bremse und Versand im Modul. Die Erkennung legt
 * einen Anlass hin, wenn Ansage ODER Meldung ihn will (cam_ansage_anlass_an()); der Sender trennt die Wege wieder.
 */

/** Die ab-Werk-Haken der Ansage dieser Linie: so stehen auch die Haken der Meldung, solange der Block nie gespeichert ist. */
function cam_meld_haken_vorgabe()
{
    return array('kamera' => 1);
}

/** Der wirksame Block 'meldung' fuer den Betrieb (ungueltig gespeichert gilt als aus und wird im Formular genannt). */
function cam_meld_block($cfg = null)
{
    if ($cfg === null) { $cfg = cam_ansage_cfg(); }
    list($b) = meld_block(array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, cam_ansage_anlaesse(), cam_meld_haken_vorgabe());
    return $b;
}

/** Die Beanstandungen eines gespeicherten Blocks (leer = gueltig). */
function cam_meld_bean($cfg = null)
{
    if ($cfg === null) { $cfg = cam_ansage_cfg(); }
    list(, $f) = meld_block(array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, cam_ansage_anlaesse(), cam_meld_haken_vorgabe());
    return $f;
}

/** Der Kontext des Moduls: Datenordner (data/plugins/<ordner>, daraus der Absender) und Texte - wie bei der Ansage. */
function cam_meld_k()
{
    return cam_ansage_k();
}

/** Fuer die Ansage nur Eintraege, deren Ansage-Haken gesetzt ist; ein Eintrag ohne bekannten Anlass bleibt wie bisher. */
function cam_meld_nur_ansage(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = cam_ansage_cfg(); }
    $anl = cam_ansage_anlaesse();
    $aus = array();
    foreach ($l as $e) {
        if (is_array($e) && array_key_exists(meld_anlass_von($e), $anl) && !cam_ansage_anlass_sprache(meld_anlass_von($e), $cfg)) { continue; }
        $aus[] = $e;
    }
    return $aus;
}

/** Die Eintraege an SignalBot melden. Protokoll: eine Zeile, wenn gesendet oder gescheitert (nie der Text). */
function cam_meld_senden(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = cam_ansage_cfg(); }
    $b = cam_meld_block($cfg);
    if (empty($b['ein']) || !$l) { return null; }
    $a = meld_regel_senden($l, $b, cam_meld_k());
    if ($a['regel'] === '' || in_array($a['regel'], array('BREMSE', 'STAND', 'ORDNER'), true)) {
        cam_log(meld_regel_kurz($a));
    }
    return $a;
}

/** Der Knopf "Testmeldung senden": array(angenommen, Satz). Geht an Haken, Sperre und Bremse vorbei. */
function cam_meld_test()
{
    $r = meld_testmeldung(cam_meld_k());
    cam_log('Testmeldung an SignalBot: ' . ($r[0] ? 'angenommen' : 'nicht angenommen'));
    return $r;
}
