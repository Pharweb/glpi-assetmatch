#!/bin/bash
# AssetMatch on SRV-GLPI: first install of the version on main (Git copy of
# Pharweb/glpi-assetmatch, main), 0.1.0 or later.
# Database, by the install of the plugin: new empty tables
# (glpi_plugin_assetmatch_anomalies, _exceptions, _actions, _snapshots,
# _settings, _useraccesses; from 0.3.0 also _mdmconnections, _mdmdevices), one right added to the profiles
# (plugin_assetmatch, given only to the profiles that can write the
# configuration), two automatic actions (licence, analysis: every night
# between 1 am and 6 am) and the settings of the plugin. glpi_plugins,
# glpi_profilerights, glpi_crontasks and glpi_configs are saved first
# (mariadb-dump) in ~/plugins-backup.
# The plugin reads the assets of GLPI and changes nothing in them by itself:
# only a correction clicked and confirmed in the plugin changes an item.
# Needs the deploy key of assetmatch_key.sh (SSH alias github-assetmatch).
# If the plugin is already on this server: STOP, nothing changed.
# Without argument: checks everything, changes nothing.
# With "apply": does it (backup first). Can be run again (marker).
set -u
G=/var/www/html/glpi
K=assetmatch
D=$G/plugins/$K
REF=$G/plugins/resaplanner
B=$HOME/plugins-backup
MARK=$B/$K-install.done
FPM=php8.5-fpm
MODE=${1:-check}
STAMP=$(date +%Y%m%d-%H%M%S)
TMP=$(mktemp -d)
trap 'sudo rm -rf "$TMP"' EXIT

stop() { echo "STOP: $*"; exit 1; }
console() { sudo -u www-data php "$G/bin/console" "$@"; }

echo "Mode: $MODE"
[ "$(hostname)" = "SRV-GLPI" ] || stop "this is not SRV-GLPI"
[ -f "$G/bin/console" ] || stop "no GLPI in $G"
if [ -f "$MARK" ]; then
  echo "Already done (marker $MARK)."
  console plugin:list | grep -E "^\| $K "
  exit 0
fi
[ "$MODE" = "check" ] || [ "$MODE" = "apply" ] || stop "argument: nothing (check) or apply"
systemctl is-active -q "$FPM" || stop "$FPM is not active"

# --- 1. Checks (nothing changed) ---------------------------------------
GV=$(console --version 2>/dev/null | grep -oP '\d+\.\d+\.\d+' | head -1)
case "$GV" in 11.*) ;; *) stop "GLPI version is '$GV' (11 expected)";; esac
sudo test -e "$D" && stop "$D already exists"
console plugin:list 2>/dev/null | grep -qE "^\| $K " && stop "GLPI already lists a plugin $K"
DB=$(sudo php -r '$s=(string)file_get_contents($argv[1]); echo preg_match("~\\\$dbdefault\\s*=\\s*([\x27\"])(.*?)\\1~", $s, $m) ? $m[2] : "";' "$G/config/config_db.php")
[ -n "$DB" ] || stop "name of the database not read"
[ -z "$(sudo mariadb -N "$DB" -e "SHOW TABLES LIKE 'glpi\_plugin\_${K}\_%'")" ] || stop "tables glpi_plugin_${K}_* already exist"
[ "$(sudo mariadb -N "$DB" -e "SELECT COUNT(*) FROM glpi_profilerights WHERE name LIKE 'plugin\_${K}%'")" = 0 ] || stop "rights plugin_$K already exist"
[ "$(sudo mariadb -N "$DB" -e "SELECT COUNT(*) FROM glpi_configs WHERE context = 'plugin:$K'")" = 0 ] || stop "settings plugin:$K already exist"

# code: same Git access as the copy of resaplanner
URL=$(sudo git -c safe.directory="$REF" -C "$REF" remote get-url origin 2>/dev/null) || stop "cannot read the Git remote of $REF"
URL=${URL/glpi-resaplanner/glpi-$K}; URL=${URL/github-resaplanner/github-$K}
case "$URL" in *github-$K*glpi-$K*) ;; *) stop "unexpected Git address: $URL";; esac
sudo git clone -q --branch main "$URL" "$TMP/$K" || stop "git clone failed ($URL): deploy key added (${K}_key.sh)?"
V=$(sudo grep -oP "PLUGIN_ASSETMATCH_VERSION', '\K[^']+" "$TMP/$K/setup.php")
C=$(sudo git -c safe.directory="$TMP/$K" -C "$TMP/$K" rev-parse --short HEAD)
[[ "$V" =~ ^0\.[0-9]+\.[0-9]+$ ]] || stop "main is version '$V', not 0.x"

echo "GLPI $GV, $K $V ($C) ready, database $DB"

if [ "$MODE" != "apply" ]; then
  echo "Check done, nothing changed."
  exit 0
fi

# --- 2. Backup -----------------------------------------------------------
mkdir -p "$B" || stop "cannot create $B"
( umask 077; sudo mariadb-dump --single-transaction "$DB" glpi_plugins glpi_profilerights glpi_crontasks glpi_configs | gzip > "$B/$K-before-$STAMP.sql.gz.part" ) || stop "dump failed"
[ "$(zcat "$B/$K-before-$STAMP.sql.gz.part" | grep -cE 'CREATE TABLE `glpi_(plugins|profilerights|crontasks|configs)`')" = "4" ] || stop "dump without the four tables"
mv "$B/$K-before-$STAMP.sql.gz.part" "$B/$K-before-$STAMP.sql.gz"
echo "1. Backup: $B/$K-before-$STAMP.sql.gz"

# --- 3. Code ---------------------------------------------------------------
sudo mv "$TMP/$K" "$D" || stop "move of the code failed"
sudo chown -R www-data:www-data "$D" || stop "chown failed"
sudo git config --global --get-all safe.directory 2>/dev/null | grep -qxF "$D" \
  || sudo git config --global --add safe.directory "$D" || stop "git safe.directory failed"
sudo git -C "$D" config remote.origin.fetch '+refs/heads/*:refs/remotes/origin/*' || stop "git config failed"
[ "$(sudo git -C "$D" rev-parse --short HEAD)" = "$C" ] || stop "Git copy of $D not readable"
sudo systemctl reload "$FPM" || stop "reload of $FPM failed"
sleep 2
echo "2. Code in place: $D ($C), $FPM reloaded"

# --- 4. Install in GLPI ----------------------------------------------------
console plugin:install -n "$K" || stop "plugin:install failed: see $G/files/_log/php-errors.log; to go back: remove $D (nothing else changed)"
console plugin:activate -n "$K" || stop "plugin:activate failed"
console cache:clear -n || stop "cache:clear failed"
sleep 3
LINE=$(console plugin:list | grep -E "^\| $K ")
echo "$LINE"
echo "$LINE" | grep -q "| $V " || stop "GLPI does not show the version $V"
echo "$LINE" | grep -q '| Activ' || stop "$K is not active"
echo "3. Plugin installed and activated"

# --- 5. Checks -------------------------------------------------------------
for T in anomalies exceptions actions snapshots settings useraccesses; do
  [ -n "$(sudo mariadb -N "$DB" -e "SHOW TABLES LIKE 'glpi_plugin_${K}_$T'")" ] || stop "table glpi_plugin_${K}_$T missing"
done
N=$(sudo mariadb -N "$DB" -e "SELECT COUNT(*) FROM glpi_profilerights WHERE name = 'plugin_$K'")
N2=$(sudo mariadb -N "$DB" -e "SELECT COUNT(*) FROM glpi_profilerights WHERE name = 'plugin_$K' AND rights > 0")
[ "${N:-0}" -gt 0 ] || stop "right plugin_$K missing"
NC=$(sudo mariadb -N "$DB" -e "SELECT COUNT(*) FROM glpi_crontasks WHERE itemtype LIKE 'GlpiPlugin%Assetmatch%' AND name IN ('licence','analysis')")
[ "$NC" = 2 ] || stop "automatic actions missing ($NC of 2)"
echo "   tables present; right on $N profiles, given to $N2 of them; 2 automatic actions"

touch "$MARK"
echo "Install of AssetMatch $V done: type the licence key (Setup > Plugins > AssetMatch), then Assets > Recoupement du parc > Run the analysis now."
