# Security policy

Thank you for helping keep the games list and its visitors safe.

## What this covers

This policy covers the list site at https://games.dragonsys.org and the code in this repository: the pages (the static
game pages under `/games/` too), `/join`,
`/leave`, `/register` and `/unregister`, the hourly check, how the list reads a game's listing file and icon, the rate
limit, and the looks.

The wiki at `/wiki/` is MediaWiki, which is not part of this repository. A flaw in MediaWiki itself belongs to its own
project, but how the list sets it up (the rules in `public/.htaccess`, and what the deploy leaves alone) is in scope,
and so is the bot tool `scripts/wiki_bot.php`, which signs in to it.

A listed game is its own project on its own server. A problem in a game, or in an engine such as RealmForge or
bnt-enhanced, belongs to that game's admin or to that engine's repository, not here. A problem in how the list
*treats* a game (for example, a listing file that makes the list misbehave) is in scope.

## Supported versions

Only the latest release gets security fixes. The site always runs it, and the version is shown in the footer of every
page.

| Version | Supported |
|---------|-----------|
| Latest release | Yes |
| Anything older | No |

## How to report a problem

Please report it privately, not in a public issue, a pull request or a discussion:

1. Open the repository's **Security** tab.
2. Choose **Report a vulnerability**.
3. Fill in the form. Only I can see it.

It helps if you include:

- what the problem is and what someone could do with it;
- the steps to show it, meaning the address, the request (method, path and fields) and what came back;
- for a problem with reading a game, a sample listing file or the address of a test game that shows it;
- the version from the site's footer, or the commit you tested.

Please don't include real passwords, keys or anyone's personal data. Test only against your own copy of the list, or with
gentle, ordinary requests on the live site. That means no load testing, no scanning at volume, and nothing that changes
or removes games you do not run.

## What happens next

I aim to reply within a week, to say I have your report and whether I can reproduce it. I fix confirmed problems in a new
release as soon as I can, and I tell you before it goes out. Once it is fixed I publish a security advisory on GitHub,
and I credit you there if you want to be named.

Please keep the problem private until the fix is released.

## Usually not a vulnerability

Some things are normally not treated as vulnerabilities:

- Rate limits being reached, or the site being slow under a flood of requests.
- What a listed game shows about itself, since the list displays what the game's own listing file says.
- Reports from automated scanners that show no way to cause harm, such as version banners or missing headers that do not
  apply to these pages.
- Problems that need someone's own browser or computer to be compromised first.

If you are not sure, report it privately anyway.
