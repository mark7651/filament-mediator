# 02: Prepared images on upload

**What to build:** An editor uploads a phone photo lying on its side and weighing megabytes; the library stores it turned upright and scaled to the configured longest side. An image that is already upright, small enough and of the target type is stored untouched, without re-encoding. Ported from airyads' PreparedImage. Spec: `.scratch/spatie-v1/spec.md`.

**Blocked by:** 01

**Status:** ready-for-agent

- [ ] An EXIF-rotated JPEG is stored upright, with sides read off the stored file
- [ ] An image larger than the longest side is scaled down at the configured quality
- [ ] An already-fine image is stored byte for byte as it arrived
- [ ] The type is kept unless config says to redraw it into another format
- [ ] Temporary files are cleaned up whether the upload succeeds or fails
- [ ] Tests through the upload service with real image fixtures
