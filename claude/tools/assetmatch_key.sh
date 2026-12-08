#!/bin/bash
# Read-only deploy key for Pharweb/glpi-assetmatch, same pattern as the
# resaplanner one (SSH alias github-resaplanner in root's ~/.ssh/config).
# Without argument: shows what would be done. With "apply": does it.
set -u
MODE=${1:-check}
CFG=/root/.ssh/config
KEY=/root/.ssh/github-assetmatch
stop() { echo "STOP: $*"; exit 1; }

echo "Mode: $MODE"
sudo test -f "$CFG" || stop "no $CFG"
sudo grep -qE '^Host github-resaplanner\b' "$CFG" || stop "no 'Host github-resaplanner' block in $CFG"
echo "Model block:"
sudo awk '/^Host github-resaplanner/{f=1;print;next} /^Host /{f=0} f' "$CFG" | grep -viE 'IdentityFile'
if sudo grep -qE '^Host github-assetmatch\b' "$CFG"; then echo "Block github-assetmatch already present."; fi
if sudo test -f "$KEY"; then echo "Key $KEY already present."; fi

if [ "$MODE" != "apply" ]; then echo "Check done, nothing changed."; exit 0; fi

sudo test -f "$KEY" || sudo ssh-keygen -q -t ed25519 -N '' -C "SRV-GLPI glpi-assetmatch" -f "$KEY" || stop "ssh-keygen failed"
if ! sudo grep -qE '^Host github-assetmatch\b' "$CFG"; then
  sudo cp -a "$CFG" "$CFG.bak-assetmatch" || stop "backup of $CFG failed"
  { echo; sudo awk '/^Host github-resaplanner/{f=1} /^Host /&&!/github-resaplanner/{f=0} f' "$CFG" \
      | sed -e 's/^Host github-resaplanner/Host github-assetmatch/' \
            -e "s|^\([[:space:]]*IdentityFile[[:space:]]\+\).*|\1$KEY|"; } | sudo tee -a "$CFG" >/dev/null
fi
sudo chmod 600 "$CFG" "$KEY"
echo "Block added:"
sudo awk '/^Host github-assetmatch/{f=1;print;next} /^Host /{f=0} f' "$CFG"
echo
echo "Public key to add to GitHub (Pharweb/glpi-assetmatch > Settings > Deploy keys, read-only):"
sudo cat "$KEY.pub"
