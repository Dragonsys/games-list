#!/usr/bin/env bash
# Checks the rules in the two .htaccess files on a real Apache: CI runs it in the "Apache rules" job. It needs apache2
# with mod_rewrite, and sudo. It serves a copy of the repository twice, without PHP, so only the status codes and redirect
# addresses count:
#   127.0.0.1:8088  the subdomain, whose document root is the deploy folder;
#   127.0.0.1:8089  the main domain, with the deploy folder inside it at /domains/games/, as on the cPanel server.
set -euo pipefail

repo=$(cd "$(dirname "$0")/.." && pwd)
main=/srv/list-rules
site=$main/domains/games

sudo rm -rf "$main"
sudo mkdir -p "$site/.well-known/acme-challenge"
sudo rsync -a --exclude=.git "$repo/" "$site/"
echo token | sudo tee "$site/.well-known/acme-challenge/check" > /dev/null
# A stand-in for the wiki, which only the server has: two index.php files that say which one answered.
sudo mkdir -p "$site/public/wiki/mw-config"
echo wiki-index | sudo tee "$site/public/wiki/index.php" > /dev/null
echo wiki-installer | sudo tee "$site/public/wiki/mw-config/index.php" > /dev/null
sudo chmod -R a+rX "$main"

sudo tee /etc/apache2/sites-available/list-rules.conf > /dev/null <<EOF
Listen 127.0.0.1:8088
Listen 127.0.0.1:8089
<Directory $main>
    AllowOverride All
    Require all granted
</Directory>
<VirtualHost 127.0.0.1:8088>
    DocumentRoot $site
</VirtualHost>
<VirtualHost 127.0.0.1:8089>
    DocumentRoot $main
</VirtualHost>
EOF
sudo a2enmod -q rewrite
sudo a2ensite -q list-rules
sudo apache2ctl configtest
sudo apache2ctl restart
sleep 1

fail=0
expect() {
    local want=$1 port=$2 host=$3 path=$4 got
    got=$(curl -s -o /dev/null -w '%{http_code}' -H "Host: $host" "http://127.0.0.1:$port$path")
    if [ "$got" = "$want" ]; then
        echo "ok    $want  $host$path"
    else
        echo "FAIL  $host$path answered $got, expected $want"
        fail=1
    fi
}

# Checks that a redirect sends the browser to the given path (and query), not just that it redirects. Only the path is
# compared, because Apache puts the test server's port into the address.
redirects_to() {
    local want=$1 port=$2 host=$3 path=$4 got
    got=$(curl -s -o /dev/null -w '%{redirect_url}' -H "Host: $host" "http://127.0.0.1:$port$path" | sed -E 's#^https?://[^/]*##')
    if [ "$got" = "$want" ]; then
        echo "ok    -> $want  $host$path"
    else
        echo "FAIL  $host$path redirected to '$got', expected $want"
        fail=1
    fi
}

# Checks which file answered, by the first line of what came back: the test copy has no PHP, so a .php file is sent as
# it is.
answers() {
    local want=$1 port=$2 host=$3 path=$4 got
    got=$(curl -s -H "Host: $host" "http://127.0.0.1:$port$path" | head -n 1)
    if [ "$got" = "$want" ]; then
        echo "ok    = $want  $host$path"
    else
        echo "FAIL  $host$path answered '$got', expected $want"
        fail=1
    fi
}

g=games.dragonsys.org
# The list's own host name: pages go to public/index.php, files in public/ are served.
expect 200 8088 "$g" /
expect 200 8088 "$g" /realmforge
expect 200 8088 "$g" /assets/default.css
expect 200 8088 "$g:443" /
expect 200 8088 GAMES.DragonSys.org /
# A folder with its own index.html (the game pages) gets that page, after a redirect that adds the slash.
expect 200 8088 "$g" /games/
expect 200 8088 "$g" /games/bnt/
expect 200 8088 "$g" /games/bnt/assets/logo.webp
expect 200 8088 "$g" /games/header.js
expect 200 8088 "$g" /games/fonts/fonts.css
expect 301 8088 "$g" /games
expect 301 8088 "$g" /games/bnt
redirects_to /games/ 8088 "$g" /games
redirects_to /games/bnt/ 8088 "$g" /games/bnt
redirects_to "/games/bnt/?from=list" 8088 "$g" "/games/bnt?from=list"
expect 403 8088 example.com /games/
# The wiki: a folder gets its slash, its files and folders are served, and any other address is a page for its index.php.
expect 301 8088 "$g" /wiki
redirects_to /wiki/ 8088 "$g" /wiki
redirects_to /wiki/mw-config/ 8088 "$g" /wiki/mw-config
answers wiki-index 8088 "$g" /wiki/
answers wiki-index 8088 "$g" /wiki/index.php
answers wiki-index 8088 "$g" /wiki/Main_Page
answers wiki-index 8088 "$g" "/wiki/LoGD:Forest"
answers wiki-installer 8088 "$g" /wiki/mw-config/
expect 403 8088 example.com /wiki/
# The app's own folders and files never are.
expect 403 8088 "$g" /config/
expect 403 8088 "$g" /src/autoload.php
expect 403 8088 "$g" /storage/
expect 403 8088 "$g" /README.md
expect 403 8088 "$g" /.htaccess
expect 403 8088 "$g" /public/router.php
# Any other host name is refused, also straight into public/.
expect 403 8088 example.com /
expect 403 8088 example.com /public/index.php
expect 403 8088 example.com /public/assets/default.css
expect 403 8088 games.dragonsys.org.example.com /
expect 403 8088 www.games.dragonsys.org /
# Certificate renewals still work under any name.
expect 200 8088 example.com /.well-known/acme-challenge/check
# Through the main domain's folder.
expect 403 8089 dragonsys.org /domains/games/
expect 403 8089 dragonsys.org /domains/games/public/
expect 403 8089 dragonsys.org /domains/games/public/index.php
expect 403 8089 dragonsys.org /domains/games/public/assets/default.css
expect 403 8089 dragonsys.org /domains/games/config/
expect 403 8089 dragonsys.org /domains/games/src/autoload.php

if [ "$fail" != 0 ]; then
    sudo tail -n 20 /var/log/apache2/error.log || true
    exit 1
fi
echo 'All .htaccess rules hold.'
