# Conventions for code using f4php/db

These rules apply to every recipe and to any application code written with
f4php/db. The goal: code an experienced PHP developer can read, change and
own without help.

## Choosing an implementation tier

Recipes show a **Tier 1** (conventional) solution and, only where a real need
exists, **Tier 2** (customized) or **Tier 3** (extended) alternatives.

1. Always evaluate the Tier 1 implementation first.
2. Use a higher tier only when a concrete requirement makes the simpler one
   insufficient. Each higher tier in a recipe names the requirement that
   justifies it.
3. Never escalate for extensibility, future-proofing, architectural purity or
   hypothetical requirements.
4. Do not bring techniques from a higher tier into a lower-tier solution
   without the requirement that justifies them.
5. Prefer what f4php/db already provides over custom implementations.
6. Prefer straightforward application code over new abstractions when both
   solve the problem.
7. When you choose a higher tier, be able to state the exact requirement that
   made it necessary (and say so in a short comment or commit message).

## Where query code lives

- Write the query where the code needs its result: a controller/handler, a
  model method, a CLI command. The recipes use plain functions only so that
  each example can be read and tested on its own; the `namespace Recipes;`
  line exists for the tests and should not be copied.
- Do not add a repository, service, query-object or wrapper class around a
  single query. Extract a function or method when the *same* query is needed
  in several places — not in anticipation.
- One builder chain per query, from `DB::select()`/`DB::insert()`/… to the
  execution method (`asTable()`, `asRow()`, `asValue()`, `commit()`), is the
  normal shape. It reads top to bottom like the SQL it produces.

## Values vs. SQL text

- **Values** (anything from users, requests, files, other systems) go only
  through equality keys (`['email' => $email]`) or placeholders: `{#}` for a
  scalar, `{#,...#}` for an array, `{#::#}` for a subquery. They are bound as
  parameters, never interpolated.
- **Everything else is SQL**: table and column names, array *keys* of
  `where()`/`set()`/`values()`, `orderBy()` arguments, join conditions,
  expressions. Never build these from input; map input through an allowlist
  (`match`) as in `optional-filters.php`.
- Array *values* are never column names, in any method (they are bound data,
  or a subquery when you pass a builder): `on(['a.id' => 'p.author_id'])`
  compares with the string `'p.author_id'`. To compare two columns use
  `F4\DB\OnConditionCollection::of('a.id', 'p.author_id')` (imported as
  `matching`), or write the condition as an SQL string.
- Plain identifiers (`status`, `p.status`, `post p`, `title headline`) are quoted
  automatically. Inside SQL expressions you write the quotes yourself:
  `'"view_count" >= {#}'`.
- Use `raw()` only for statements the builder cannot express; prefer builder
  methods with SQL expressions inside them.

## Results

- `asTable()` → list of rows (`[]` when empty); `asRow()` → first row or
  `null`; `asValue()` → first column of the first row or `null`;
  `commit()` → execute, return rows (empty for writes without `returning()`).
- Rows are associative arrays keyed by output column name. Keep them as
  arrays unless the application already uses objects for this data; document
  shapes with PHPDoc array shapes.
- PostgreSQL types are converted (int, float, bool, json → array); `numeric`
  and timestamps remain strings.
- Duplicate output column names throw `DuplicateColumnException`; alias them.

## Builders are mutable

`$query->where(...)` changes `$query`. That is what makes optional
conditions simple (see `optional-filters.php`), but a builder must not be
reused for a second, different query. Share a plain conditions array instead
of cloning builders (see `pagination.php`).

## Database

PostgreSQL is the default and primary target; recipes use PostgreSQL SQL
(`NOW()`, `ILIKE`, `RETURNING`, `ON CONFLICT`, `jsonb`). The optional SQLite
and MySQL adapters do not support every recipe as written.
