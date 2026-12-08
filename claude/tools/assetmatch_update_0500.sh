#!/bin/bash
# AssetMatch 0.5.0 on SRV-GLPI (from 0.4.1): monthly PDF report, networks
# of the locations, history of the sessions, statuses to set, AccessLife
# accounts and Microsoft Intune (through AccessLife) as clues, optional
# automatic acceptance of the proposals.
# Database: one table added (glpi_plugin_assetmatch_sessions) and one
# automatic action added (Report, "Monthly report of the assets"); nothing
# else changes. The tables of the plugin are saved first (mariadb-dump) in
# ~/plugins-backup, with the folder of the plugin.
# The automatic acceptance and the monthly report are OFF until they are
# turned on in the configuration of an entity: the plugin changes nothing in
# the assets of GLPI by itself after this update.
# PHP-FPM is reloaded once the code is in place (no request cut): it empties
# the OPcache.
# The copy of the server is moved to origin/main ONLY if the difference
# between the commit in place and origin/main is limited to these files.
# Otherwise: STOP, nothing changed. If the plugin is not on this server:
# STOP, nothing changed.
# Without argument: shows what would be done, changes nothing.
# With "apply": does it (backup first). Can be run again.
set -u
G=/var/www/html/glpi
K=assetmatch
D=$G/plugins/$K
B=$HOME/plugins-backup
MARK=$B/$K-0.5.0.done
FPM=php8.5-fpm
MODE=${1:-check}
VC=PLUGIN_ASSETMATCH_VERSION
ALLOWED='^(\.gitattributes|\.github/.*|CHANGELOG\.md|README\.md|whatsnew\.yml|assetmatch\.xml|setup\.php|hook\.php|src/.*\.php|front/.*\.php|templates/.*\.twig|public/css/assetmatch\.css|locales/.*|docs/.*|claude/.*)$'

stop() { echo "STOP: $*"; exit 1; }
console() { sudo -u www-data php "$G/bin/console" "$@"; }
sg() { sudo git -c safe.directory="$D" -C "$D" "$@"; }

echo "Mode: $MODE"
[ "$(hostname)" = "SRV-GLPI" ] || stop "this is not SRV-GLPI"
[ -d "$D" ] || stop "the plugin $K is not on this server ($D missing), nothing to do"
[ -d "$D/.git" ] || stop "no Git copy in $D"
systemctl is-active -q "$FPM" || stop "$FPM is not active"
if [ -f "$MARK" ]; then
  echo "Already done (marker $MARK)."
  console plugin:list | grep -E "^\| $K "
  exit 0
fi
[ "$MODE" = "check" ] || [ "$MODE" = "apply" ] || stop "argument: nothing (check) or apply"

[ -z "$(sg status --porcelain)" ] || stop "local changes in $D: $(sg status --porcelain | head -5 | tr '\n' ' ')"
sg fetch -q origin main || stop "git fetch failed"
CUR=$(sg rev-parse --short HEAD)
NEW=$(sg rev-parse --short origin/main)
OLDV=$(grep -oP "${VC}', '\K[^']+" "$D/setup.php")
[ "$OLDV" = "0.4.1" ] || stop "the copy in place is version $OLDV, not 0.4.1"
V=$(sg show origin/main:setup.php | grep -oP "${VC}', '\K[^']+")
[ "$V" = "0.5.0" ] || stop "origin/main is version $V, not 0.5.0 (pull request not merged yet?)"

OTHER=$(sg diff --name-only HEAD origin/main | grep -v -E "$ALLOWED")
[ -z "$OTHER" ] || stop "other changes between $CUR and $NEW: $(echo $OTHER)"
echo "$K: $CUR -> $NEW, version $OLDV -> $V, files: $(sg diff --name-only HEAD origin/main | wc -l)"

DB=$(sudo php -r '$s=(string)file_get_contents($argv[1]); echo preg_match("~\\\$dbdefault\\s*=\\s*([\x27\"])(.*?)\\1~", $s, $m) ? $m[2] : "";' "$G/config/config_db.php")
[ -n "$DB" ] || stop "name of the database not read"
[ -n "$(sudo mariadb -N "$DB" -e "SHOW COLUMNS FROM glpi_plugin_${K}_rejections LIKE 'kind'")" ] || stop "column kind missing in glpi_plugin_${K}_rejections (0.4.1 not installed?)"
[ -z "$(sudo mariadb -N "$DB" -e "SHOW TABLES LIKE 'glpi\_plugin\_${K}\_sessions'")" ] || stop "table glpi_plugin_${K}_sessions already there"

if [ "$MODE" != "apply" ]; then
  echo "Check done, nothing changed."
  exit 0
fi

# 1. Backup
mkdir -p "$B" || stop "cannot create $B"
sudo tar -czf "$B/$K-$CUR.tar.gz" -C "$G/plugins" "$K" || stop "backup failed"
TABLES=$(sudo mariadb -N "$DB" -e "SHOW TABLES LIKE 'glpi\_plugin\_${K}\_%'" | tr '\n' ' ')
NT=$(echo $TABLES | wc -w)
[ "$NT" -gt 0 ] || stop "no table glpi_plugin_${K}_*"
( umask 077; sudo mariadb-dump --single-transaction "$DB" $TABLES | gzip > "$B/$K-tables-$CUR.sql.gz.part" ) || stop "dump failed"
[ "$(zcat "$B/$K-tables-$CUR.sql.gz.part" | grep -c "CREATE TABLE \`glpi_plugin_${K}_")" = "$NT" ] || stop "dump without the $NT tables"
mv "$B/$K-tables-$CUR.sql.gz.part" "$B/$K-tables-$CUR.sql.gz"
echo "1. Backup: $B/$K-$CUR.tar.gz and $NT table(s) in $B/$K-tables-$CUR.sql.gz"

# 2. Code 0.5.0, then OPcache emptied
sg reset -q --hard origin/main || stop "git reset failed"
sudo chown -R www-data:www-data "$D" || stop "chown failed"
grep -q "${VC}', '0.5.0'" "$D/setup.php" || stop "setup.php is not 0.5.0"
sudo systemctl reload "$FPM" || stop "reload of $FPM failed"
sleep 2
echo "2. Code in place ($NEW), $FPM reloaded"

# 3. GLPI: install --force records the version, adds the table and the
# automatic action; it
# leaves the plugin not activated: activated again.
console plugin:install --force -n "$K" || stop "plugin:install failed"
console plugin:activate -n "$K" || stop "plugin:activate failed"
console cache:clear -n || stop "cache:clear failed"
sleep 3
LINE=$(console plugin:list | grep -E "^\| $K ")
echo "$LINE"
echo "$LINE" | grep -q '| 0.5.0 ' || stop "GLPI does not show the version 0.5.0"
echo "$LINE" | grep -q '| Activ' || stop "$K is not active"
echo "3. Plugin updated in GLPI"
NT2=$(sudo mariadb -N "$DB" -e "SHOW TABLES LIKE 'glpi\_plugin\_${K}\_%'" | wc -l)
[ "$NT2" = "$((NT + 1))" ] || stop "$NT2 table(s) after the update, $NT before (one expected in addition)"
[ -n "$(sudo mariadb -N "$DB" -e "SHOW TABLES LIKE 'glpi\_plugin\_${K}\_sessions'")" ] || stop "table glpi_plugin_${K}_sessions missing after the update"
NC=$(sudo mariadb -N "$DB" -e "SELECT COUNT(*) FROM glpi_crontasks WHERE itemtype LIKE 'GlpiPlugin%Assetmatch%'")
[ "$NC" = "3" ] || stop "$NC automatic action(s) of the plugin, 3 expected (licence, analysis, report)"
echo "   $NT table(s) kept, table glpi_plugin_${K}_sessions added, 3 automatic actions"

touch "$MARK"
echo "Update 0.5.0 done: Assets > Recoupement du parc > Run the analysis now."
