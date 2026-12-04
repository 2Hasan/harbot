# Progress

Current state of the project. This file, together with [DECISIONS.md](DECISIONS.md) and [SPEC.md](SPEC.md), is enough to resume the work after an interruption.

## Done
- Specification approved for section 0 (questions, structure, packages, and hard parts), 4 December 2026. Decisions are recorded in [DECISIONS.md](DECISIONS.md).
- Public repository `2Hasan/harbot` created with the first commit: `docs/SPEC.md`, `LICENSE` (MIT), `.gitignore`, and `README.md`.
- `.gitattributes` added for LF line endings.

## In progress
- **Phase 1: Foundation.** Scaffolding Laravel 13 and Sail, packages, configuration, admin authentication with two-factor, audit infrastructure, settings storage, Arabic translations, design tokens, the custom Filament theme, the bot mark generator, the style page, and CI.

## Next
- Stop after phase 1 for approval of the style page (§12 and §15).

## Known issues
- **Blocked:** the runtime packages (Filament, and the exports library) cannot be installed on PHP 8.5 as published. An owner decision is needed, see D-024.
- Docker Desktop is installed but its service is stopped. Sail, PostgreSQL, and Redis need it. The local PHP install does not include `pdo_pgsql`, which is expected because the runtime runs in Sail (D-023).
- To verify: PostgreSQL 19 as an official Sail image (D-004).
- To verify: Filament 5.12.4 against the GitHub advisory for CVE-2026-48505 (D-017).
- To verify in phase 2: Nutgram 5 uses Guzzle, so the outgoing capture hook applies (D-016).
- To verify in phase 3: Nutgram 2 allows the methods needed to enforce the registrar (D-009).
- The specification still mentions resetting OPcache from the web process. The effective step is `horizon:terminate` (D-007).
