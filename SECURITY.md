# Security Policy for MPC VidPly

## Supported versions

Only the latest stable release of `mpc/mpc-vidply` receives security fixes.
See the [extension releases](https://github.com/MatthiasPeltzer/mpc-vidply/releases)
for available versions. TYPO3 compatibility is listed in the extension's
[requirements](README.md#requirements) and is separate from security support.

## Reporting a vulnerability

Use [GitHub private vulnerability reporting](https://github.com/MatthiasPeltzer/mpc-vidply/security/advisories/new).
Do not post the report in a public issue or pull request.

Include the extension, TYPO3, and PHP versions, the media type or provider,
and steps to reproduce the issue in a test installation. Include the bundled
player version if known and describe the security impact. Use sample media and
redact private URLs, access tokens, and personal data.

## Scope

This policy covers the TYPO3 integration, including media records, URL import,
rendering, the privacy layer, and how the extension bundles and loads player
assets. If a defect reproduces in the standalone player without TYPO3, use the
[standalone VidPly reporting form](https://github.com/MatthiasPeltzer/vidply/security/advisories/new).
If it depends on TYPO3 integration or you cannot tell which package is
responsible, report it to MPC VidPly. Report defects confined to an external
media service to its provider.

## Coordinated disclosure

Keep the details private while the maintainers investigate and coordinate
disclosure with you.
