# f4php/db recipes

Recommended ways to solve common database tasks with f4php/db. Each recipe is a
runnable PHP file: the code is what to write, the comments explain why, when to
choose something more complex, and what to avoid.

How to use this index (people and coding agents alike):

1. Find the row below that matches the task. Open only that recipe.
2. Start from its **Tier 1** code and adapt names to your schema.
3. Move to a higher tier only when a requirement listed in the recipe applies.

Read [conventions.md](conventions.md) once for the rules that apply to every
recipe (tiers, where query code lives, values vs. SQL text, result format).
The example tables are defined in [schema.sql](schema.sql).

## Recipes

| Recipe | Use it when you need to… | Tiers |
| --- | --- | --- |
| [selecting-records.php](selecting-records.php) | fetch rows matching fixed conditions; load one record by id/slug; get a count or other single value; use =, IN, IS NULL, comparisons, OR | 1 |
| [optional-filters.php](optional-filters.php) | build a query from optional search/filter input (forms, query strings, API params); case-insensitive search; let the user pick the sort order | 1 if-statements · 2 sort allowlist |
| [pagination.php](pagination.php) | show results page by page with a total; "load more" / infinite scroll / API cursors | 1 LIMIT/OFFSET + COUNT · 2 keyset cursor |
| [joining-tables.php](joining-tables.php) | include columns from a related table (post + author name); filter by a related table; keep rows without a match (LEFT JOIN) | 1 |
| [counting-and-grouping.php](counting-and-grouping.php) | counts or sums per group; dashboards; "authors with more than N posts" (GROUP BY / HAVING) | 1 |
| [related-records.php](related-records.php) | load child lists for many parents (posts with comments) without a query per row; nested JSON output | 1 two queries + PHP grouping · 2 PostgreSQL JSON aggregation |
| [writing-records.php](writing-records.php) | insert and get the new id; insert several rows at once; update/delete and know whether a row matched; increment a counter; handle duplicates; insert-or-update; get-or-create | 1 insert/update/delete · 2 ON CONFLICT upsert / get-or-create |
| [transactions.php](transactions.php) | several writes that must all succeed or all fail; create a record with child rows atomically | 1 DBTransaction · 2 dependent rows via subquery |

## Choosing between related recipes

- One related row per result (post → author): **joining-tables**. Many related
  rows per result (post → comments): **related-records**. Only how many:
  **counting-and-grouping**.
- Fixed conditions: **selecting-records**. Conditions that depend on input:
  **optional-filters**. Add **pagination** when the list is long.
- One write: **writing-records** (no transaction needed). Several writes that
  belong together: **transactions**.

Not covered by a recipe yet: CTEs (`with()`), set operations (`union()`),
recursive queries, and DDL. See the main [README](../README.md) for those APIs.

## Verification

Every recipe function is executed against PostgreSQL by
`tests/Recipes` in the f4php/db repository (`composer test:recipes`), using
[schema.sql](schema.sql) and a small seed data set.
