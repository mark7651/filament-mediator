# 07: Release preparation for v1.0.0

**What to build:** A developer starting a new project follows the README alone and has the library working, and the package is ready to be tagged. Spec: `.scratch/spatie-v1/spec.md`.

**Blocked by:** 02, 05, 06

**Status:** done except merge, tag and Packagist check (wait for approval)

- [ ] Config holds only keys that v1 reads
- [ ] en and uk lang files cover every string; lang files and views are publishable
- [ ] README: requirements, install steps (spatie migration, install command, migrate, media model in spatie config, plugin, trait), field, editor, places, config, policy, scope and filling, updating, no upgrade path from v0
- [ ] composer.json description, keywords and constraints match v1
- [ ] Pint and PHPStan clean, full test suite green
- [ ] Packagist's GitHub hook is confirmed active
- [ ] After the user approves: v1 merged into main, tag v1.0.0 pushed, the new version visible on Packagist
