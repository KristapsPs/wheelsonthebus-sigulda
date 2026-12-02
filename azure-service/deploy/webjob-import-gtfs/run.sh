#!/bin/bash
# Plānots WebJob (tikai API lietotnē): ikdienas ATD GTFS imports + API datu pārbūve.
set -euo pipefail
php /home/site/wwwroot/bin/import-gtfs.php
