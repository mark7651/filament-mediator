# 01: Move the core onto spatie/laravel-medialibrary

**What to build:** A host project installs the package on a fresh Laravel 13 + Filament 5 app, runs the install command and migrates, and the upload service stores a file as a spatie media row owned by the single library owner, with the configured conversions. Everything of v0 that the spatie design replaces is gone. Spec: `.scratch/spatie-v1/spec.md`.

**Blocked by:** None (can start immediately)

**Status:** ready-for-agent

- [ ] spatie/laravel-medialibrary 11 is required; Glide, its controller, route and cache, the own file table, the texts table, the relink command and the GitHub Actions workflow are removed, with their tests and config keys
- [ ] One library owner model, found or created on first use, holds every file in one collection
- [ ] The package media model extends spatie's and gives url, thumbnail url, large url, sides and a readable name; conversions (thumbnail, large, webp) come from config
- [ ] An install command publishes config and migrations and runs nothing destructive
- [ ] The upload service stores a file, refuses a disallowed type and a file over its size limit with a clear message, and strips scripts from an SVG
- [ ] Replacing a file keeps its media id
- [ ] MediaPolicy (swappable through config) and the scope and filling hooks keep working against the new model
- [ ] Tests through the upload service and the install command pass on Testbench
