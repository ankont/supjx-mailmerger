# MailMerger for Joomla

MailMerger is a Joomla component for controlled bulk mail-merge sending from a CSV data source and an HTML template, with optional asset files, preview, and batched delivery.

## Repository Layout

- `component/` contains the installable Joomla component source.
- `component/mailmerger.xml` is the component manifest used for packaging and versioning.
- `build/build.ps1` creates the installable ZIP from `component/`.
- `build/output/` contains generated ZIP artifacts.
- `build/stage/` is a temporary staging area used during packaging.
- `build.bat` is a Windows shortcut for the PowerShell build script.

## Features

- Upload a recipients CSV and render one personalized HTML email per row.
- Use the built-in editor or load the HTML body from a file.
- Optionally upload an assets ZIP and resolve file placeholders inside the template.
- Preview generated emails before sending.
- Inspect a files summary table showing matched and missing assets.
- Send in batches with optional auto-continue between batches.
- Run in dry-run mode before sending real emails.
- Restrict access by Joomla user group and optionally require an extra secret.

## How It Works

1. Install the component in Joomla.
2. Configure component options in Administrator: allowed group IDs, optional secret, sender defaults, and batching.
3. Create a frontend menu item that points to the `Send` view of `com_mailmerger`.
4. Open the page as an authorized user and upload:
   - a CSV file
   - an HTML template
   - optionally an assets ZIP
5. Run a preview pass, inspect generated output, then start batched sending.

Temporary run state is stored under Joomla's `tmp/com_mailmerger/` workspace.

## Template Placeholders

MailMerger supports simple column placeholders:

- `{Name}`
- `{Surname}`
- `{Email}`

It also supports file placeholders:

- `{file:Image}`
- `{file:Image|https://example.com/fallback.png}`

`{Field}` placeholders are replaced with escaped CSV values.
`{file:Field|fallback}` resolves to a URL for the matched asset or the fallback URL when no file is available.

## Asset Matching

When an assets ZIP is provided, the component extracts files into the workspace and tries to match them automatically:

- first from a CSV column whose name contains `file`
- otherwise from `Email` plus `.png`
- otherwise from `Name` plus `.png`

The preview/files table lets you inspect what matched, what came from CSV directly, what came from auto-match, and what is missing.

## Requirements

- Joomla component manifest format `version="4.0"`
- PHP 8.0+ (the codebase uses strict types and `match`)
- Joomla global mail settings configured for actual sending

## Installation

### Install from ZIP

1. Build the package locally or download it from GitHub Releases.
2. In Joomla Administrator go to `System -> Install -> Extensions`.
3. Upload the generated ZIP.
4. Configure component options via `Components -> MailMerger -> Options`.
5. Create a site menu item for the `Send` view.

## Build

Run either:

```bat
build.bat
```

or:

```powershell
powershell -ExecutionPolicy Bypass -File .\build\build.ps1
```

The generated package is written to:

```text
build/output/com_mailmerger-vX.Y.Z.zip
```

The version is read from `component/mailmerger.xml`.

The ZIP is created from the contents of `component/`, so the archive root stays Joomla-installable and does not include an extra source folder.

## GitHub Releases

This repository can publish the installable Joomla ZIP automatically through GitHub Actions.

Release flow:

1. Update the version in `component/mailmerger.xml`.
2. Commit and push your changes.
3. Create and push a matching tag prefixed with `v`:

```powershell
git tag v1.0.0
git push origin v1.0.0
```

4. The workflow in `.github/workflows/release.yml` will:
   - validate that the pushed tag matches the manifest version
   - run `build/build.ps1`
   - publish the generated ZIP from `build/output/` to the GitHub Release

Important:

- A tag like `v1.0.0` must match manifest version `1.0.0`.
- Generated ZIP files stay out of git history and are distributed through GitHub Releases.

## Main Files

- `component/mailmerger.xml` - component manifest
- `component/admin/config.xml` - administrator options
- `component/site/src/View/Send/HtmlView.php` - run, preview, files map, subject, and batch-send flow
- `component/site/src/Helper/Runtime.php` - workspace, upload, CSV parsing, ZIP extraction, asset auto-match
- `component/site/src/Helper/Template.php` - template token parsing and file resolution
- `component/site/src/Helper/Mailer.php` - mailer setup and plain-text alternative body generation
- `component/site/tmpl/send/default.php` - frontend UI for upload, preview, and batch progress
