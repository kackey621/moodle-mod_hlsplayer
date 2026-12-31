# Changelog

All notable changes to this project are documented here.

---

## [v1.0.5] — 2026-12-31

### Changed

- The plugin is now marked as stable (`MATURITY_STABLE`)

---

## [v1.0.4] — 2026-12-31

### Security

- The progress report no longer shows all students to a teacher who is in no group when the course uses separate groups

### Fixed

- Deleting the personal data of another activity no longer deletes the viewing progress of an unrelated HLS Player activity
- Progress is no longer stored for guests, who all share one account; stored guest progress is deleted on upgrade

---

## [v1.0.3] — 2026-12-31

### Security

- Viewing progress sent by the browser is now checked on the server: viewed time cannot grow faster than real time, and values out of range are not stored. **After upgrading, open each activity once as a teacher** so that the video length is stored; until then the percentage still comes from the browser.

---

## [v1.0.2] — 2026-12-31

### Security

- Uploaded video files now require course access and the `mod/hlsplayer:view` capability. All sites using uploaded files should upgrade.

### Fixed

- Uploaded videos failed to load in the player (404) because the generated file URL did not match the one the file handler expected

---

## [v0.1.0] — 2025-04-23

Initial release.

### Added

- HLS video playback via [Video.js 8.10.0](https://videojs.com/) (CDN)
- Dual source types: external `.m3u8` URL and file upload (`.m3u8`, `.ts`, `.aac`, `.mp4`, `.key`)
- Real-time progress tracking: maximum seconds watched and percentage displayed below the player
- Progress saved every 10 seconds, on pause, and on video end via AJAX
- Resume playback: student returns to last playback position on re-open
- Seek restriction: optional block on forward scrubbing past unwatched content
- Configurable playback speed: 0.5×, 1×, 1.5×, 2× (optional)
- Custom completion rule: `completionminview` — auto-complete when percentage threshold reached (default 95%)
- Grade book integration: full grade awarded when threshold met (binary pass/fail)
- Teacher progress report: per-student table with watch time (H:MM:SS), percentage, and last access
- GDPR Privacy API: metadata declaration, data export, and data deletion
- Full Moodle 2 backup/restore support
- PHPUnit test suite (`external_test.php`, `lib_test.php`)
- CI via GitHub Actions: PHP 8.2 and 8.3, Moodle 4.05 STABLE, PostgreSQL 13
- Language support: English (`en`) and Japanese (`ja`)
