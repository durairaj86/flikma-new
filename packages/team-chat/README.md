# Team chat (durai/team-chat)

Internal chat for a Laravel 11/12 app, kept in its own folder so other projects can use it.

## Install in another project

1. Copy this folder to `packages/team-chat` in the project.
2. In the project's `composer.json`:
   ```json
   "repositories": [{ "type": "path", "url": "packages/team-chat" }]
   ```
3. `composer require durai/team-chat:@dev`
4. Optional: `php artisan vendor:publish --tag=team-chat-config` (settings) and `--tag=team-chat-words` (word lists).

## What is in it so far (phase 1: safety)

- **App-wide upload guard** — `BlockUnsafeUploads` middleware is added to the `web` group (turn off with
  `team-chat.global_upload_guard.enabled`). Any form posting an SVG, HTML, script or program file is refused, checked by
  every part of the file name and by the real file content.
- **`SafeFile` rule** — `new SafeFile()` uses the chat limits (5 MB, allowed types, content must match the type);
  `new SafeFile(['pdf'], 2048)` for your own; `SafeFile::unsafeOnly()` only refuses unsafe files.
- **`CleanText` rule / `WordFilter`** — refuses blocked words in English and Arabic. Word lists: `resources/words/*.txt`
  (one per line), plus `word_filter.extra` and `word_filter.allow` in the config.
- Arabic messages in `lang/ar.json`.

Chat tables, the panel and notifications come in the next phases.
