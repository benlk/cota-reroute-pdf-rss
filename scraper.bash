#! /bin/bash
set -euo pipefail

# Download the Gatsby page-data payload for the header alerts.
mkdir -p build
curl --fail --silent --show-error \
    "https://cota.com/page-data/sq/d/3924597943.json" \
    | jq '.data.wp.themeGeneralSettings.acfHeaderAlerts.alerts' \
    > build/acf-options.json
