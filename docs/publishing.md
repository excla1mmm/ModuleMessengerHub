# Publishing

The module is free and open source (GPL-3.0-or-later). It will be published through
[mikopbx/module-applications](https://github.com/mikopbx/module-applications) — notes from reading that repository on
21.11.2026 (rules 0.3.0, schema v1; the process is a pilot, TERMS/PUBLISHER_AGREEMENT are still drafts).

## Publishing from GitHub (same scheme as the owner's GitLab modules)

`develop` — tests and a package on every push. `master` — the same, then the `publish` job of `.github/workflows/ci.yml`
does what `infrastructure/ci-templates/module-publish.yml` does in GitLab:

1. uploads `ModuleMessengerHub.1.<run>.zip` to `files.miko.ru` over WebDAV (`/update.miko.ru/MikoPBXPlugins/ModuleMessengerHub`)
   and creates a public share link;
2. registers the release on `lic.miko.ru` (`/restapi/v1/addNewRelease`, GUID `ModuleMessengerHub`, `MINPBXVER` from
   `module.json`, changelog = commit subjects since the previous `v*` tag);
3. tags the commit `v<version>`.

Repository secrets (Settings → Secrets and variables → Actions), same names as in GitLab:
`OWNCLOUD_AUTH`, `WEBDAV_ROOT`, `SHARE_API_URL`, `MIKO_LIC_HOST`, `MIKO_LIC_VENDOR_ID`, `MIKO_LIC_API_KEY`.
Repository variable `RELEASE_NOW` (optional): `false` (default) registers a prerelease that is promoted in the vendor
cabinet, `true` makes it visible to clients at once. Secrets reach only the `publish` job, which runs only on a push to
`master` (never on pull requests).

## What CI does here

`.github/workflows/ci.yml`: on every push/PR to `develop` and `master` — `php -l`, `php Tests/run-all.php`,
`scripts/package-module.sh` → the zip as a workflow artifact (version `1.<run number>`). On `master` it also publishes (section above).
The shared `mikopbx/.github-workflows/extension-publish.yml` used by MIKO modules uploads to releases.mikopbx.com on
`master` with MIKO secrets — do not use it here.

## How a submission works

1. A PR to module-applications adds exactly one file `applications/ModuleMessengerHub/application.yaml`
   (`templates/application.yaml`, `schema/application.schema.json`): `module_id`, `name`, `description`,
   `repo` (public GitHub URL), `commit` (**full 40-char SHA**, not a tag/branch), `license` (SPDX),
   `support_email`, `maintainers`, `compatibility {min_pbx_version, max_pbx_version, architectures}`.
2. Checks: terms checkbox, publisher-agreement comment, `tools/validate.py` (rules APP/PKG/MJ/CODE), then an
   install test in a clean `mikopbx/mikopbx` container (**no outbound network**, x86_64/arm64 as declared): install,
   `php -l`, enable, workers, `/check` (skip if absent), disable, uninstall (module row and dir must disappear),
   no `Uncaught`/`Throwable`/`ErrorException` log lines mentioning the module. The package is built by
   `git archive <commit>` — not by our script — hence `.gitattributes export-ignore`.
3. AI review (blockers must cite a rule), then a MIKO CODEOWNER approves that exact commit. A new commit or a rules
   or image change resets the approval.
4. After merge the module is registered to the publisher account; **versions are still uploaded in the MIKO
   cabinet**. No new PR per release — only when application data changes or MIKO asks for a newly checked commit.

## Before submitting — checklist

- [x] `developer` / `support_email` in `module.json`: MIKOLAB / ebek@miko.ru (decided; the same address is in README and SECURITY.md).
- [x] `SECURITY.md` naming the support e-mail.
- [x] README lists every outbound connection (SEC-004): api.telegram.org, platform-api2.max.ru, the optional proxy,
      local REST on 127.0.0.1; the bundled Russian Trusted Root CA (file, SHA-256 fingerprint, source, used only for MAX).
- [x] SEC-005 "writes only to its own dir and DB": the hub creates its own restricted Core API key (localhost-bound,
      `read`, `admin` only on two Local STT paths; reason: pull model, Plan/07) and deletes it on uninstall
      (`HubApiKey::remove()` is called from `Setup`).
- [x] `LICENSE` (GPL) is inside the package built by `scripts/package-module.sh` (the build fails without it).
- [x] `.gitlab-ci.yml` removed (it held MIKO internal paths); CI is GitHub Actions only.
- [x] Install test without outbound network: run by the module-applications PR checks (x86_64, arm64); before that
      the release build passed the station check of EGOR-102 (11.12.2026: install/upgrade, 23 sources available,
      no `Uncaught`/`Throwable`).
- [x] Architectures: x86_64 and arm64, both covered by the module-applications install test (the container tests
      the current PBX image only).
- [x] Release order (owner decision 11.12.2026): the hub is released **without** waiting for Cloud STT 1.120 and
      ModuleCloudAISupervisor `/runtime`. Until they ship, those sources show the "update the module" hint (Cloud STT)
      or stay calm (Cloud AI); `min_version` of `cloud_ai.paused` stays `TODO(release)` in `ModuleStatusSource`.
- [x] Version format `X.Y[.Z]` growing between uploads (CI packages `1.<run number>`).
