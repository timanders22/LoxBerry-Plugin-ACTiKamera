#!/bin/bash
# ACTi Kamera - preupgrade
#
# $1 IST KEIN PFAD. Es ist eine zehnstellige Zufallskennung aus &generate(10);
# der Arbeitsordner steht im SECHSTEN Argument. Bis 1.9.16 stand hier
#   mkdir -p "$ARGV1"; cp ... "$ARGV1/cam.json"
# also ein Verzeichnis, das es so nicht gibt - und weil jeder Schritt mit
# 2>/dev/null stumm war, waere ein Ausfall niemandem aufgefallen. Getragen hat
# die Konfiguration allein die Zweitschrift <ordner>.backup.json.
#
# Gesichert wird deshalb in einen GESCHWISTERORDNER neben dem Datenordner:
# der Installer loescht data/plugins/<ordner>/ ohne jede Bedingung, aber
# "rm -rf .../<ordner>/" trifft "<ordner>.upgrade_sicherung" nicht. Der Punkt
# im Namen ist der ganze Unterschied.
# [upgrade_daten] Argumente des Installers festhalten - unten sichert der gemeinsame Baustein
# [upgrade_daten] upgrade_daten.sh (neben diesem Skript) den ganzen Datenordner.
UPGD_ORDNER="$3"; UPGD_WURZEL="$5"
[ -f "$(dirname "$0")/upgrade_daten.sh" ] || { echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - das Paket ist unvollstaendig, nichts angefasst."; exit 2; }
# [upgrade_daten] Einstellungen und Dienstmerker festhalten; nach einem abgebrochenen Update zuerst dessen Stand herstellen.
. "$(dirname "$0")/upgrade_daten.sh" && upgrade_daten_anfang "$UPGD_ORDNER" "$UPGD_WURZEL" "$(dirname "$0")"

ARGV3=$3
ARGV5=$5
PFOLDER="${ARGV3:-actikamera}"
# 05.11.2026: ein Ordnername mit "/" oder "." waere ein Pfad hinaus (dieselbe Formel wie MGiSmart und Govee).
case "$PFOLDER" in
    ''|.|..|*/*) echo "<FAIL> Unbrauchbarer Ordnername '$PFOLDER' - nichts angefasst."; exit 2 ;;
esac
BASE="${ARGV5:-$LBHOMEDIR}"

# Die LoxBerry-Wurzel. Der Installer uebergibt sie als fuenftes Argument;
# $LBHOMEDIR gilt nur mit config/plugins UND data/plugins darunter. Sonst wird
# vom eigenen Ablageort aufwaerts gesucht, und Wurzel ist nur, was
# config/plugins, data/plugins UND config/system/general.json traegt
# (Regeln/06). Ohne Wurzel wird gewarnt und nichts getan.
#
# Bis 1.9.21 stand hier nur BASE="${ARGV5:-$LBHOMEDIR}": fehlten beide, lagen
# alle Pfade ab / - in einem Wurzelbaum mit Schreibrecht legte preupgrade.sh
# /data/plugins/<ordner>.upgrade_laeuft an, postinstall.sh
# /data/plugins/<ordner>.archiv, postupgrade.sh /log/plugins/<ordner>, und die
# Deinstallation loeschte /config/plugins/<ordner>.backup.json (in WSL
# gemessen, Pruefung-ACTiKamera-1.9.22, Faelle W1-W5).
ac_wurzel_suchen() {
    ac_v=$(cd "$(dirname "$(readlink -f "$0")")" 2>/dev/null && pwd)
    ac_i=0
    while [ -n "$ac_v" ] && [ "$ac_v" != "/" ] && [ $ac_i -lt 8 ]; do
        if [ -d "$ac_v/config/plugins" ] && [ -d "$ac_v/data/plugins" ] \
           && [ -f "$ac_v/config/system/general.json" ]; then
            echo "$ac_v"; return 0
        fi
        ac_v=$(dirname "$ac_v"); ac_i=$((ac_i + 1))
    done
    return 1
}
if [ -z "$BASE" ] || [ ! -d "$BASE/config/plugins" ] || [ ! -d "$BASE/data/plugins" ] || [ ! -f "$BASE/config/system/general.json" ]; then
    BASE=$(ac_wurzel_suchen) || BASE=""
fi
if [ -z "$BASE" ]; then
    echo "<WARNING> Es wurde kein LoxBerry-Wurzelverzeichnis gefunden: weder als"
    echo "<WARNING> fuenftes Argument noch in \$LBHOMEDIR, und oberhalb dieses Skripts"
    echo "<WARNING> traegt kein Verzeichnis config/plugins, data/plugins und"
    echo "<WARNING> config/system/general.json. Es wurde nichts gesichert."
    exit 2
fi

# 0. Die Marke "Aktualisierung laeuft" - als ERSTES, vor jedem anderen
#    Schritt. Zwischen der neuen Cron-Datei und postinstall.sh liegt fast eine
#    Minute (Regeln/06). Solange die Marke gilt, speichert die Plugin-Seite
#    nichts und der Minutentakt tut nichts; postupgrade.sh entfernt sie als
#    Letztes. Sie liegt NEBEN dem Datenordner, weil purge_installation den
#    Ordner selbst loescht. Fuer die Sperre der Seite gilt sie hoechstens
#    3600 s - eine abgebrochene Installation darf die Seite nicht fuer immer
#    stilllegen.
#
#    Seit 1.9.23 (Entscheidung 1 vom 29.09.2026, Befund I1) entscheidet
#    ausserdem ALLEIN ihr Vorhandensein - ohne Altersvergleich -, ob
#    postinstall.sh eine Aktualisierung vor sich hat: nur dann spielt es die
#    Zweitschrift ein, sonst legt es sie als .alt beiseite. Laesst sie sich
#    nicht anlegen, bricht dieses Skript deshalb ab (vor purge_installation):
#    ohne Marke hielte postinstall.sh das Update fuer eine Neuinstallation und
#    legte die Einstellungen beiseite. Bis 1.9.22 stand hier nur eine Warnung.
#    Ob sie schon VOR diesem Lauf lag (abgebrochener Versuch desselben
#    Updates), braucht Schritt 0b.
MARKE="$BASE/data/plugins/$PFOLDER.upgrade_laeuft"
AC_MARKE_VORHER=0
if [ -f "$MARKE" ]; then AC_MARKE_VORHER=1; fi
mkdir -p "$BASE/data/plugins" 2>/dev/null
{ date +%s > "$MARKE"; } 2>/dev/null
if grep -Eq '^[0-9]+$' "$MARKE" 2>/dev/null; then
    echo "<OK> Bis zum Ende der Aktualisierung speichert die Plugin-Seite nichts."
else
    echo "<FAIL> Die Marke fuer die laufende Aktualisierung liess sich nicht anlegen: $MARKE"
    echo "<FAIL> Ohne sie hielte postinstall.sh dieses Update fuer eine Neuinstallation und"
    echo "<FAIL> legte die Einstellungen beiseite. Die Aktualisierung wird abgebrochen; die"
    echo "<FAIL> bisherige Fassung bleibt unveraendert installiert."
    exit 2
fi

# 0a. Die Befehlsbruecke anhalten (seit 1.9.32, E-E5; Bauart Ferien 1.2.29
#     preupgrade): die Marke liegt schon - der Waechter im Minutentakt startet
#     sie bis postupgrade.sh nicht neu. Bis 1.9.31 gab es keine Bruecke (dann
#     fehlt die Datei).
BBSH="$BASE/bin/plugins/$PFOLDER/befehlsbruecke.sh"
if [ -f "$BBSH" ]; then
    echo "<INFO> Befehlsbruecke: $(timeout 40 bash "$BBSH" stop 2>&1 | head -n 1)"
fi

# 0b. Einen ALTEN Sicherungsbestand wegraeumen, bevor neu gesichert wird
#     (Entscheidung 1, letzter Satz; Befund I4). Bis 1.9.22 legte "mkdir -p"
#     den Ordner nur an: was von einem frueheren Vorgang darin lag, spielte
#     postupgrade.sh bei diesem Update ein - gemessen mit letztesbild2.jpg
#     einer laengst ausgetragenen Kamera (Fall F7); fehlte cam.json, kam eine
#     alte cam.json der Sicherung zurueck. Ausnahme wie KODI-NG 1.2.12: lag
#     die Marke schon vor diesem Lauf, hat ein frueherer Versuch DIESES
#     Updates abgebrochen, und seine Sicherung kann die einzige Abschrift
#     sein - sie bleibt und wird ergaenzt.
SICHER="$BASE/data/plugins/$PFOLDER.upgrade_sicherung"
if [ -e "$SICHER" ] || [ -L "$SICHER" ]; then
    if [ "$AC_MARKE_VORHER" = "1" ]; then
        echo "<INFO> Die Upgrade-Sicherung unter $SICHER bleibt liegen: ein frueherer Versuch"
        echo "<INFO> dieses Updates hat abgebrochen (seine Marke lag noch); sie wird ergaenzt."
    else
        case "$SICHER" in
            */data/plugins/?*.upgrade_sicherung) rm -rf "$SICHER" 2>/dev/null ;;
        esac
        if [ -e "$SICHER" ] || [ -L "$SICHER" ]; then
            echo "<WARNING> Unter $SICHER liegt eine Sicherung aus einem frueheren Vorgang, die sich"
            echo "<WARNING> nicht entfernen liess. postupgrade.sh spielte sie ein - bitte von Hand entfernen."
        else
            echo "<INFO> Eine Upgrade-Sicherung aus einem frueheren Vorgang wurde entfernt, damit"
            echo "<INFO> dieses Update keinen alten Stand einspielt."
        fi
    fi
fi
mkdir -p "$SICHER"
chmod 0700 "$SICHER" 2>/dev/null
# ---------- Update-Schutz (05.11.2026, Bauart Govee 0.9.34) ----------
# plugininstall.pl bricht nur bei Rueckgabewert >1 vor purge_installation ab. Die Kopie entsteht als <Ziel>.neu.<pid>, traegt 0600,
# BEVOR Inhalt hineinkommt, wird mit cmp verglichen und erst dann per mv an ihren Platz gestellt: eine heile Sicherung bleibt heil.
ZS_FEHL=""
zs_hinlegen() {   # $1 Quelle, $2 Ziel
    [ -d "$2" ] && return 1
    zs_neu="$2.neu.$$"
    rm -f "$zs_neu" 2>/dev/null
    if { : > "$zs_neu"; } 2>/dev/null && chmod 600 "$zs_neu" 2>/dev/null \
       && cp "$1" "$zs_neu" 2>/dev/null && cmp -s "$1" "$zs_neu" \
       && mv -f "$zs_neu" "$2" 2>/dev/null; then
        return 0
    fi
    rm -f "$zs_neu" 2>/dev/null
    return 1
}
zs_schluss() {   # Fehlschlag gesammelt: Marke weg, Abbruch vor purge_installation
    [ -n "$ZS_FEHL" ] || return 0
    echo "<FAIL> Nicht gesichert:$ZS_FEHL - die Aktualisierung wird abgebrochen, damit der Purge die Originale nicht loescht."
    echo "<FAIL> Die bisherige Fassung bleibt installiert. Bitte Platz und Rechte unter config/plugins und data/plugins pruefen."
    [ "$AC_MARKE_VORHER" = 1 ] || rm -f "$MARKE" 2>/dev/null
    exit 2
}

# 1. Konfiguration
if [ -f "$BASE/config/plugins/$PFOLDER/cam.json" ]; then
    if ! zs_hinlegen "$BASE/config/plugins/$PFOLDER/cam.json" "$SICHER/cam.json"; then
        echo "<WARNING> Die Konfiguration konnte nicht gesichert werden."
        ZS_FEHL="$ZS_FEHL cam.json"
    fi
fi
# Seit 1.9.32 (E-E11): neue Anlagen senden ab Werk ueber MQTT; eine bestehende
# bleibt, wie sie ist. Ist MQTT hier aus (oder fehlt der Schluessel in einer
# eingerichteten Datei - dann liest das Plugin 0), sagt es eine Zeile.
if [ -f "$BASE/config/plugins/$PFOLDER/cam.json" ] && command -v php >/dev/null 2>&1; then
    if php -r '$d = json_decode((string) @file_get_contents($argv[1]), true); if (!is_array($d)) { exit(1); }
        $r = $d; foreach (array("aktionstoken", "ausloeser_token", "ausloeser_token2", "ausloeser_token3", "ausloeser_token4") as $s) { unset($r[$s]); }
        exit((array_key_exists("mqtt_enabled", $d) ? empty($d["mqtt_enabled"]) : count($r) > 0) ? 0 : 1);' \
        "$BASE/config/plugins/$PFOLDER/cam.json" 2>/dev/null; then
        echo "<INFO> MQTT ist in dieser Anlage aus. Neue Anlagen senden ab 1.9.32 ab Werk ueber MQTT - einschalten im Reiter MQTT (empfohlen; der HTTP-Endpunkt bleibt)."
    fi
fi
# Das Protokoll wird NICHT gesichert. purge_installation raeumt
# log/plugins/<ordner>/ beim Upgrade nicht ab (Regeln/06, Abschnitt
# purge_installation). Das Zurueckkopieren in postupgrade.sh ueberschrieb das
# laufende Protokoll mit dem Stand von hier - gemessen in WSL
# (Pruefung-ACTiKamera-1.9.20/messe_upgradeluecke.sh, Fall takt): die Zeile,
# die der Minutentakt zwischen Cron-Installation und postinstall schrieb, war
# danach weg.

# 2. Was im Webordner liegt. Der Installer raeumt BEIDE webfrontend-Ordner ab;
#    bis 1.9.16 war letztesbild.jpg nach jedem Update weg, waehrend
#    letztesbild.json im Archiv ueberlebte und weiter ein Bild meldete -
#    ALTER in Loxone zeigte auf eine Datei, die es nicht mehr gab.
WEB="$BASE/webfrontend/html/plugins/$PFOLDER"
if [ -d "$WEB" ]; then
    for E in "$WEB"/letztesbild*.jpg "$WEB"/zeitraffer*.mp4; do
        [ -e "$E" ] && cp -p "$E" "$SICHER/" 2>/dev/null
    done
fi

# 3. Aufnahmen aus dem Verzeichnis holen, das der Installer gleich abraeumt.
#    Dies ist der EINZIGE Zeitpunkt, zu dem sie noch da sind: postinstall.sh
#    laeuft erst danach, und dann ist data/plugins/<ordner>/ leer.
zs_schluss
ALT="$BASE/data/plugins/$PFOLDER"
NEU="$BASE/data/plugins/$PFOLDER.archiv"
if [ -d "$ALT" ]; then
    mkdir -p "$NEU" 2>/dev/null
    # Verschieben, nicht kopieren: eine halb kopierte Kopie waere schlimmer
    # als keine, und Platz fuer zwei Archive hat eine SD-Karte selten.
    # Alle vier Kennziffern - bis 1.9.16 nannte die Liste nur Kamera 1, die
    # Aufnahmen der Kameras 2 bis 4 blieben liegen und wurden geloescht.
    for I in "" 2 3 4; do
        for E in "bilder$I" "clips$I" "timelapse$I" "letztesbild$I.json" "betrieb$I.json"; do
            [ -e "$ALT/$E" ] && [ ! -e "$NEU/$E" ] && mv "$ALT/$E" "$NEU/" 2>/dev/null
        done
    done
    [ -e "$ALT/herzschlag.json" ] && [ ! -e "$NEU/herzschlag.json" ] \
        && mv "$ALT/herzschlag.json" "$NEU/" 2>/dev/null
fi
# befehle/ ueberlebt das Update bewusst nicht: die Befehlsbruecke legt den Ordner samt Optionsdatei beim
# Start neu an (Regeln/06, Entscheidung des Hausherrn 15.11.2026). Alles andere im Datenordner traegt der
# Baustein unten ueber das Update.
UPGD_OHNE="befehle"
# [upgrade_daten] Gemeinsamer Baustein (Werkzeuge/gemeinsam/upgrade_daten.sh): den ganzen Datenordner
# [upgrade_daten] neben den Ordner sichern; misslingt das, bricht die Aktualisierung mit Rueckgabe 2 ab.
if [ -f "$(dirname "$0")/upgrade_daten.sh" ] && . "$(dirname "$0")/upgrade_daten.sh"; then
    upgrade_daten_sichern "$UPGD_ORDNER" "$UPGD_WURZEL" || exit 2
else
    echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - die Aktualisierung wird abgebrochen,"
    echo "<FAIL> die bisherige Fassung bleibt installiert."
    exit 2
fi
exit 0
