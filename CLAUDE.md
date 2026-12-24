# CLAUDE.md

Guidance for AI agents working in this repository.

## Attribution — REQUIRED

All commits, pull requests, and issue comments are authored by the repo
owner, with no AI attribution of any kind:

- Commit author AND committer: `Jon Imms <60996163+JonImmsWordpressDev@users.noreply.github.com>`
- NEVER add `Co-Authored-By: Claude ...` or any other co-author trailer.
- NEVER add `Claude-Session: ...` trailers or session links.
- NEVER add "Generated with Claude Code" (or similar) footers/badges to
  commit messages, PR titles, PR bodies, or comments.

## Releases

- Don't bump the version. `.github/workflows/release.yml` publishes a release
  every night when plugin code has merged to `main` and its checks passed. It
  stamps the version on the release tag, not on `main`, so the version on
  `main` is older than the latest release. That is expected.
- Every pull request needs a `## Changelog` section in its description. Its
  bullets become the release's changelog, so write them for site owners:
  `* Fixed: ...`, `* Improved: ...` or `* Added: ...`. An `Added:` bullet makes
  a minor version, anything else a patch. Write `None` when no user would
  notice.
- To choose a version (a new major, say), set it in all three places in a pull
  request: the `Version:` header and `SWPS_VERSION` define in
  `stratawp-seo.php`, and `Stable tag:` in `readme.txt`. It releases as soon as
  it merges and the checks pass.

## Specs

- Every new design spec in `docs/superpowers/specs/` starts with a
  **Product gate** section, directly under the title and date. The template
  and scoring rules are in `docs/product-gate.md`.
- Score the gate before writing the implementation plan. Any row scoring 0
  means fill it in, or ask Jon whether to drop the feature. Don't plan around
  the gap.
- If the spec calls a model at runtime, include the AI rows (eval set,
  guardrails, run cost per month).
