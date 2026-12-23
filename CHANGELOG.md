# Changelog

What changes for a site, by release. The form is that of [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), with each entry
on one line and without markup, because a site shows them as plain text. The top entry carries the version of `App\Narvi`.

## [0.1.0] - 2026-12-23

### Added

- Pages made of blocks, with drafts, a history that can be restored, a trash, and redirects from old paths.
- A visual builder for pages, for the header and for the footer.
- Blocks, from layout blocks to ready-made sections, and composite blocks that are installed without a build.
- A theme with colours, fonts, corners and spacing, checked for contrast.
- A media library that shows each image at the right size.
- A contact form, as the first module.
- An MCP server, local and over HTTP with access tokens, through which an AI agent builds and manages the site.
- The commands narvi:install, narvi:doctor and narvi:starter, which install a site, check it and give it something to edit.
- An archive of each release, with its packages and its assets, so that a server needs only PHP and PostgreSQL.
- Updates from the panel, in the terminal or at night, only to releases signed by the project, with a copy of the database and a way back when one fails.
- A daily look for new releases, with a mail to the administrators when one fixes a security problem.
