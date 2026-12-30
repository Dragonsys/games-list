# Deploying

Publishing a release on GitHub uploads it to the list's site on the cPanel server
([.github/workflows/deploy.yml](../.github/workflows/deploy.yml)). Nothing else deploys: pushes to `dev` and `main` only
run the checks.

## What it does

1. It checks out the release's tag, and stops if the tag is not `v` plus the version in `src/Version.php`.
2. It copies the release's files over SSH with `rsync` into the site's folder, leaving out the `.git*` files, `.github/`,
   `tests/`, `docs/`, `art/`, `sonar-project.properties`, `phpstan.neon.dist`, `scripts/seed_demo.php` and
   `scripts/wiki_bot.php`.
3. It makes the folder match the release, so a file the release no longer has is removed. The files the server keeps for
   itself are never sent, changed or removed: `config/local.php` (the database settings), `storage/`, cPanel's
   `.well-known/` (certificate renewals) and `cgi-bin/` at any depth (so also in `public/` when that is the document
   root), `error_log` files, `.user.ini`, `php.ini`, and `public/wiki/`, where the wiki lives ([WIKI.md](WIKI.md)).
4. It asks the site for its home page and reports the answer. This only warns, because a new install answers 503 until
   its database is set up ([INSTALL.md](INSTALL.md)).

The deploy never touches the database. A release that changes it says so in the changelog, and then
`scripts/install.php` has to be run on the server once the files are up ([INSTALL.md](INSTALL.md)). The release that adds the
`gl_` table prefix is one of these: until the script has renamed the tables, the list answers with an error.

Before the upload, the deploy keeps cPanel's own lines in the `.htaccess` files. cPanel writes some settings into the
`.htaccess` of the document root as blocks that start with a `# ... BEGIN cPanel-generated ...` line and end with its
`END cPanel-generated` line, and the site's PHP version from **MultiPHP Manager** is one of them. The deploy reads each
live `.htaccess` that the release has (the top one, and `public/.htaccess`) and adds every such block to the end of the
release's copy before sending it, so a release never sets the site back to the server's default PHP. The run's summary
says in how many files it kept them.

Each run is recorded as a GitHub deployment to the `production` environment, with a link to the site, so the
repository's **Deployments** list shows which release is live and when it went up. The run's summary gives the release
and its commit, who started it (a published release or a manual run), how many files were sent and removed, and how the
site answered. The link is the `SITE_URL` repository variable (**Settings → Secrets and variables → Actions →
Variables**), or `https://games.dragonsys.org` when it is not set.

To redeploy a release, run the Deploy workflow from the Actions tab and give it the tag, such as `v0.1.0`.

## Setting it up

In cPanel, the subdomain `games.dragonsys.org` has its own folder, which is its document root
(`public_html/domains/games`). SSH access is switched on for the account, with a key pair made for the deploy only
(cPanel → **SSH Access → Manage SSH Keys**: generate or import it, then **Authorize** the public key). The server needs
`rsync`, which cPanel servers have.

In the repository's **Settings → Secrets and variables → Actions**, add these secrets:

| Name | Needed | What it holds |
|------|--------|---------------|
| `CPANEL_HOST` | yes | The server's host name for SSH. |
| `CPANEL_PORT` | no | The SSH port; 22 when not set. |
| `CPANEL_USER` | yes | The cPanel account's user name. |
| `CPANEL_SSH_KEY` | yes | The deploy key's private key, the whole file. |
| `CPANEL_SSH_PASSPHRASE` | no | The private key's passphrase, if it has one. |
| `CPANEL_PATH` | yes | The site's folder on the server, such as `/home/<user>/public_html/domains/games`, the folder that is the subdomain's document root ([INSTALL.md](INSTALL.md)). |
| `CPANEL_KNOWN_HOSTS` | no | The server's host key line, as `ssh-keyscan -p <port> <host>` prints it, so the deploy refuses a server that answers with a different key. Without it the deploy reads the key from the server on each run and warns. |

The job runs in the `production` environment (created by its first run), so the environment's protection rules can
require an approval before a release is uploaded. While a needed secret is missing, the deploy is skipped with a notice.
The key's passphrase reaches `ssh-add` through a helper file that is deleted at once, and the key is never written
anywhere except the job's own folder, which is removed with it.

After the first release has been uploaded, finish the server setup with [INSTALL.md](INSTALL.md).
