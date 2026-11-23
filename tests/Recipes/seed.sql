-- Representative data for the recipe tests. Ids are assigned in insert order.

INSERT INTO author (name, email, password_hash, active) VALUES
    ('Alice', 'alice@example.com', 'hash-alice', true),   -- id 1
    ('Bob',   'bob@example.com',   'hash-bob',   true),   -- id 2
    ('Carol', 'carol@example.com', 'hash-carol', false),  -- id 3, inactive, no posts
    ('Dave',  'dave@example.com',  'hash-dave',  true);   -- id 4, no posts

INSERT INTO post (author_id, slug, title, status, view_count, published_at, created_at) VALUES
    (1, 'hello-world',     'Hello World',          'published', 120, '2026-01-10 09:00:00+00', '2026-01-09 09:00:00+00'), -- 1
    (1, 'second-thoughts', 'Second Thoughts',      'published',  15, '2026-02-01 09:00:00+00', '2026-01-30 09:00:00+00'), -- 2
    (1, 'unfinished',      'Unfinished Draft',     'draft',       0, NULL,                     '2026-03-01 09:00:00+00'), -- 3
    (2, 'bobs-first',      'Bob''s First Post',    'published', 300, '2026-02-01 09:00:00+00', '2026-01-31 09:00:00+00'), -- 4
    (2, 'old-news',        'Old News',             'archived',   40, '2025-06-01 09:00:00+00', '2025-05-30 09:00:00+00'), -- 5
    (2, 'percent-sign',    '100% Coverage',        'published',   7, '2026-03-05 09:00:00+00', '2026-03-04 09:00:00+00'), -- 6
    (2, 'another-draft',   'Another Draft',        'draft',       0, NULL,                     '2026-03-06 09:00:00+00'); -- 7

INSERT INTO comment (post_id, author_name, body, created_at) VALUES
    (1, 'Eve',   'Great start!',      '2026-01-11 10:00:00+00'),
    (1, 'Frank', 'Welcome.',          '2026-01-12 10:00:00+00'),
    (4, 'Eve',   'Nice one, Bob.',    '2026-02-02 10:00:00+00'),
    (5, 'Grace', 'Still relevant.',   '2025-06-02 10:00:00+00');

INSERT INTO post_tag (post_id, tag) VALUES
    (1, 'intro'),
    (4, 'intro');
