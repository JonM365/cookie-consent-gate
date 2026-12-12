# Cookie Consent Gate

WordPress cookie banner that blocks analytics and embeds until the visitor accepts. Setup notes are in `readme.txt`.

## Releasing a change
1. Change the code, and raise `Version:` and `CCG_VERSION` in `cookie-consent-gate.php`.
2. Commit, then tag and push: `git tag v2.2.1 && git push origin main v2.2.1`
3. GitHub builds the zip and publishes the release. Sites then offer the update.

Bundles [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker) (MIT).
