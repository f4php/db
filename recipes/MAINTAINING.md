# Maintaining the recipes

For people (and agents) changing the recipe collection itself. Users of the
library only need [README.md](README.md) and [conventions.md](conventions.md).

## Format of a recipe

A recipe is one ordinary PHP file. It has no metadata or special syntax.

1. A header docblock: the problem in everyday words ("Use for: …"), the tiers
   with a one-line summary each, and related recipes.
2. `namespace Recipes;` and `use` statements. The namespace exists so the
   tests can load all recipes together.
3. `// Tier 1 — Conventional` section: one or more plain functions with typed
   parameters, array-shape `@return` types, and comments that explain
   behavior the code does not show (defaults, edge cases, why). Do not
   comment what the next line obviously does.
4. Optional `// Tier 2 — Customized` / `// Tier 3 — Extended` sections. Each
   starts with "Requirement that justifies it:" and changes only what that
   requirement needs. Leave a tier out when no realistic requirement exists.
5. A closing comment with **What to avoid** (the over-engineering an agent is
   likely to produce, and when it *would* be justified) and **Modifying this
   code** (small, local edits that keep the structure).

Recipes use the tables in [schema.sql](schema.sql). Extend the schema rather
than inventing tables that exist in only one recipe.

## Adding or changing a recipe

1. Write or edit `recipes/<task>.php`, following the format above.
2. Add a row to the table in [README.md](README.md): what it solves in the
   words a developer would use, and its tiers.
3. Test every function in `tests/Recipes/` (`QueryRecipesTest` for reads,
   `WriteRecipesTest` for writes); extend `tests/Recipes/seed.sql` if needed.
4. Run `composer test:recipes` (PostgreSQL, see below) and `composer stan`.
5. Review it as an experienced PHP developer would: is it the simplest
   correct code? Could an agent read it as permission for more architecture?

## Tests

`composer test:recipes` runs `tests/Recipes` with its own bootstrap and
`F4\Config`, because recipes call `DB::select()` etc. exactly like application
code and therefore use the configured adapter.

- Recipe functions are executed against a real PostgreSQL database. The
  default is `f4php_db_recipes` on localhost as the current OS user; override
  with `F4_RECIPES_DB_HOST`, `F4_RECIPES_DB_PORT`, `F4_RECIPES_DB_NAME`,
  `F4_RECIPES_DB_USER`, `F4_RECIPES_DB_PASSWORD`. **Every test drops and
  recreates the recipe tables**, so use a scratch database
  (`createdb f4php_db_recipes`). Without a reachable database these tests are
  skipped, not failed.
- Without a database: PHP syntax, index coverage, Markdown links, packaging
  (`export-ignore`, `bin`) and the consumer installer (`AgentInstallerTest`).
- Generated SQL is asserted by recording the `BEFORE_SQL_SUBMIT` hook.
  Statements run by `DBTransaction` do not trigger that hook, so transaction
  recipes are verified through the resulting data.

## Agent entry points

- **In this repository**: `AGENTS.md` (Codex, Cursor, Copilot, …) has a short
  recipes section; `CLAUDE.md` imports it with `@AGENTS.md`.
- **In applications** that install f4php/db with Composer:
  `vendor/bin/f4php-db-agents install` (see [bin/f4php-db-agents](../bin/f4php-db-agents))
  adds a marked block to the application's `AGENTS.md` and makes Claude Code
  see it through `CLAUDE.md`. The block contains only the selection rules and
  links into `vendor/f4php/db/recipes/`, so the recipes always match the
  installed package version and nothing is duplicated.

Why an explicit command: as of 2026-11 no major agent documents loading
instruction files from Composer dependencies. Codex reads `AGENTS.md` from the
project root down to the working directory; Cursor and Copilot read the
project's `AGENTS.md` files; Claude Code reads `CLAUDE.md` (and `AGENTS.md` only
when no `CLAUDE.md` exists) and loads nested files only after touching files
in that directory. Composer does not run scripts of dependencies, so the
application developer has to opt in once.

### Other f4php packages

Each package should ship its own command that manages its own block,
delimited by `<!-- BEGIN <package> … -->` / `<!-- END <package> -->`, and link
to its own `recipes/README.md`. Blocks of different packages coexist in one
`AGENTS.md`. All of them create the same `CLAUDE.md` stub (`@AGENTS.md`) and
skip it when it exists. Once several packages exist, a single shared command
(e.g. in the f4 framework package) could install all blocks; until then the
per-package command is the simplest thing that works.

## Open questions for the pilot

- Tier naming: "Tier 1/2/3" is explicit but abstract; recipes so far never
  needed Tier 3.
- `recipes/schema.sql` ships with the package as documentation; it is not a
  migration.
- Whether recipes should become part of the API documentation (README) or
  stay separate.
