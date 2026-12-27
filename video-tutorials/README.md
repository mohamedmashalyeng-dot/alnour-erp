# Arabic explainer videos

Records one narrated video per ERP page (Playwright + edge-tts + ffmpeg) against a LOCAL DEMO database, never real data.

1. `php.ini` here enables the PHP extensions; migrate a fresh `demo.sqlite` (`DB_DATABASE=<path>`), then run `seed-demo.php` and `seed-demo-2.php` with `VIDEO_DEMO_PASSWORD` set.
2. Serve `public/` on 127.0.0.1:8123 with the same `DB_DATABASE`. Finance/HR are off by default (`ERP_DISABLED_FEATURES`); serve a second instance without `finance,hr` and set `VIDEO_BASE` to record those.
3. `node run.mjs [id ...]` records into `out/<id>.mp4`; `node gen-index.mjs` builds `out/site/` (uploaded as `public/tutorials/`).

Scenarios (narration text + what to highlight) live in `scenarios*.mjs`. Videos are not committed.
