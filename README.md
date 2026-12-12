# Cookie Consent Gate

WordPress cookie banner that blocks analytics and embeds until the visitor accepts. Setup notes are in `readme.txt`.

## Releasing a change
1. Change the code, and raise `Version:` and `CCG_VERSION` in `cookie-consent-gate.php`.
2. Commit and push to `main`.
3. On GitHub, open **Actions > Release > Run workflow**. It builds the zip and publishes the release, and sites then offer the update.

Bundles [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker) (MIT).
