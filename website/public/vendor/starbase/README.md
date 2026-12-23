# Starbase components

Components from [Starbase](https://starbase.zweiundeins.gmbh), unmodified, as `bin/via-starbase` installed
them. `starbase.lock.json` holds their versions and hashes, and `website/app.php` registers them with
`Config::withStarbase()`. Update them from the repository root:

    bin/via-starbase update --dir website/public/vendor/starbase

Starbase is MIT licensed, Copyright (c) 2026 zwei und eins gmbh and starbase contributors, see `LICENSE`.
The `sb-qr-code` bundle contains [uqr](https://github.com/unjs/uqr) 0.1.3, MIT licensed, Copyright (c)
Project Nayuki and (c) 2023 Anthony Fu, see `uqr.LICENSE`.
