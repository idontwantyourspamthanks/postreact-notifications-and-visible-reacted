# Fork-specific changes (`2.5.2h3`)

This fork carries patches on top of upstream `sebo/postreact` releases.
The current branch is `dpad/2.5.2h3`, sitting on top of upstream `v2.5.2`.

The fork name — *postreact-notifications-and-visible-reacted* — names
the two themes:

1. **Notifications**: making per-reaction notifications track and clean
   up correctly, plus a per-user delivery preference.
2. **Visible reacted**: surfacing the user's own reaction state on the
   reaction button.

Each is described below in the same shape: *what changed*, *what it
achieves*, *why it's done that way*.

---

## 1. Per-reaction notification tracking

### Files touched
- `notification/type/postreact_notification.php`
- `controller/react_controller.php`
- `event/main_listener.php`

### What changed
- `get_item_id()` returns `$data['postreact_id']` (the auto-increment
  PK of `sebo_postreact_table`) instead of falling through to
  `post_id` / `PR_N_item_id`.
- `react_controller::add_reaction` captures
  `(int) $this->db->sql_nextid()` after the INSERT and threads it
  through to `handle_postreact_notification` as a 5th argument.
- `react_controller::remove_reaction` now SELECTs `postreact_id`
  alongside `icon_id, react_time` and threads it through the same
  way.
- `main_listener::handle_postreact_notification` gains
  `$postreact_id = 0` and forwards it to `add_postreact_notification`
  / `remove_postreact_notification`.
- `add_postreact_notification` sets `'postreact_id' => …` in the
  `$pr_notification_data` array, which is what `get_item_id` reads.
- `remove_postreact_notification` switches from
  `delete_notifications('…', $post_id, false, $user_id_logged)` to
  `delete_notifications('…', $postreact_id)`.

### What it achieves
The original delete path keyed notifications by `post_id`, so:

- Alice reacts to OP's post → OP gets one notification (item_id =
  post.id).
- Bob reacts to the same post → OP gets a second notification (also
  item_id = post.id, but phpBB stores it as a separate row keyed by
  the receiving user).
- Alice removes her reaction → controller calls
  `delete_notifications('…', post_id, false, alice_id)` which by
  phpBB's semantics removes notifications **about** alice (the
  sender) on this `item_id`. That worked, but the broader risk was
  that *any* per-post deletion call could collapse multiple-author
  notification rows. With one row per *reaction* keyed by
  `postreact_id`, deletion is exact.

### Why this approach
- `postreact_id` already exists on `sebo_postreact_table` as the auto-
  increment PK — no new columns needed for tracking.
- phpBB's notification framework looks up by item_id, so we get
  per-reaction storage and lookup for free; no separate mapping
  table.
- `0` as the default for the new function arg means the change is
  source-compatible: if anyone calls the older 4-arg signature, the
  delete just no-ops on `item_id = 0` rather than crashing.

---

## 2. Per-user "notify me once per post" preference

### Files touched
- `migrations/install_data_2_3_1h.php` (new migration)
- `event/main_listener.php`
- `language/en/common.php`
- `styles/prosilver/template/event/ucp_notifications_content_after.html` (new template)

### What changed
- New migration adds `user_postreact_notify_mode` to `phpbb_users`
  (`UINT:1`, default `0`). Depends on `install_data_2_3` so it sits
  alongside (not in series with) the upstream `install_data_2_5`
  migration — both fresh installs and upgrades from the old
  `2.3.1h1` build resolve correctly.
- `add_postreact_notification` now SELECTs the post author's
  `user_postreact_notify_mode` and computes
  `$notification_item_id`:
  - mode `0` (every): `postreact_id` — one notification per reaction.
  - mode `1` (single): `post_id` — phpBB deduplicates by item_id, so
    the recipient gets at most one notification per post regardless
    of how many people react.
- `remove_postreact_notification` looks up the same mode (via
  `posts JOIN users ON poster_id`) and:
  - mode `0` (every): deletes the exact notification by
    `postreact_id`.
  - mode `1` (single): returns early without deleting — the
    notification is keyed by `post_id` and other reactions on the
    same post still exist, so removing one user's reaction must
    not collapse the notification record.
- Two new event subscribers wire up a checkbox in *UCP > Board
  preferences > Notifications*:
  - `core.ucp_notifications_output_notification_types_modify_template_vars`
    → `ucp_notifications_display` assigns
    `S_POSTREACT_NOTIFY_MODE` once per request (guarded by a
    boolean instance flag because the event fires multiple times).
  - `core.ucp_notifications_submit_notification_is_set` →
    `ucp_notifications_save` reads `postreact_notify_mode` from the
    request and `UPDATE`s the column.
- `language/en/common.php` gains `POSTREACT_NOTIFY_MODE` and
  `POSTREACT_NOTIFY_MODE_EXPLAIN`.
- New event template renders the checkbox panel inside the existing
  notification options form.

### What it achieves
On a busy post, a user can opt out of getting a separate notification
for every reaction. With the checkbox enabled they get one
notification per post (the first reaction creates it, subsequent
reactions are deduplicated by `item_id`).

### Why this approach
- Stored as a flag on the user, not the poster: the *recipient* of
  notifications chooses the cadence, since the original poster is
  the one being notified. The lookup in `add`/`remove` is therefore
  on `posts.poster_id → users.user_postreact_notify_mode`.
- Default is `0` (every reaction) to preserve pre-fix behaviour for
  existing users; only opt-in changes the cadence.
- Single mode deliberately *skips* deletion in remove — a `post_id`-
  keyed notification is shared across all reactors, so deleting it
  on any individual remove would erase context for the recipient.
  We accept that the notification can outlive its triggering
  reaction. (The notification body says "reactions on your post"
  generally, not "X reacted" specifically.)
- The boolean instance flags on the two UCP handlers exist because
  the corresponding events fire once per registered notification
  type. Without them we'd assign template vars / write to the DB
  N times per request.

---

## 3. Visible "has-reacted" state on the reaction button

### Files touched
- `styles/prosilver/template/event/viewtopic_body_post_buttons_after.html`
- `styles/all/theme/ajax_call.js`
- `styles/prosilver/theme/main.css`

### What changed
- The react button's class list gains `has-reacted` when the
  viewing user is in `postrow.ICON_CHECK` for that post:
  ```
  {% for check in postrow.ICON_CHECK %}{% if check.post_id == postrow.MY_PID %} has-reacted{% endif %}{% endfor %}
  ```
- `ajax_call.js` adds/removes `has-reacted` on the toggle button
  inside the `added` / `removed` branches of the AJAX response
  handler, so click-driven state changes update without a reload.
- `main.css` adds two rules that fill the SVG icon (and stroke the
  inner plus glyph) when `has-reacted` is present.

### What it achieves
A user can see at a glance which posts they've already reacted to
without hovering or opening the popup.

### Why this approach
- Server-side initial render via the existing `ICON_CHECK` data
  means the state is correct on page load with no extra round trip.
- Client-side toggle via JS keeps the state in sync after AJAX
  add/remove without re-rendering the post.
- Pure-CSS visual treatment: no DOM additions, no JS theming logic,
  no risk of conflict with the existing dark-mode CSS variables.

---

## Migration ordering

The fork's migration graph at 2.5.2h3b:

```
install_schema
  └── install_data
        └── install_data_2_1
              └── install_data_2_1_1
                    └── install_data_2_3
                          ├── install_data_2_3_1h   ← fork-only (adds user_postreact_notify_mode)
                          ├── install_data_2_5     ← upstream 2.5 (adds icon_order)
                          │     └── install_data_2_5_0h3   ← fork-only (topic/post_id indexes)
                          └── install_data_2_5_2     ← upstream 2.5.2 (butt_position config — BROKEN, see below)
                                └── install_data_2_5_2h3   ← fork-only (re-asserts indexes)
                                      └── install_data_2_5_2h3b ← fork-only (fixes butt_position config)

install_acp_module
  └── install_acp_module_1_3_5
```

`install_data_2_5` and `install_data_2_5_2` are the upstream chain;
`install_data_2_3_1h`, `install_data_2_5_0h3`, `install_data_2_5_2h3`
and `install_data_2_5_2h3b` are fork-only. `install_data_2_5_2h3`
re-asserts the same indexes as `install_data_2_5_0h3` — `add_index` is
idempotent, so it is safe no matter which path a board arrives by:

- **Fresh install on 2.5.2h3**: both upstream and fork migrations run
  in dependency order.
- **Upgrade from 2.5.0h3 → 2.5.2h3**: `install_data_2_5_0h3` is already
  recorded; `install_data_2_5_2` and `install_data_2_5_2h3` run.
- **Upgrade from upstream 2.5.2 → 2.5.2h3**: `install_data_2_5_2` is
  already recorded; `install_data_2_5_0h3` and `install_data_2_5_2h3`
  run, and the duplicate index adds are no-ops.

### Upstream bug: `install_data_2_5_2` config in `update_schema`

Upstream's `install_data_2_5_2` places `config.add`/`config.remove` for
`sebo_postreact_butt_position` inside `update_schema()`/`revert_schema()`.
The migrator ignores config operations in `update_schema()`, so the
config is never created — an undefined-index notice on the PostReaction
ACP page. `install_data_2_5_2h3b` runs after the whole h3 chain and
performs the config.add in `update_data()`, where it belongs. `config.add`
is a no-op if the config already exists, so it is safe for boards that
already created it manually.

Neither carries an `effectively_installed()` for the column add or the
indexes. That relies on phpBB's migration ledger to prevent re-runs.
Worth adding one to `install_data_2_3_1h` if the fork ever ships outside
our own hands — `db_tools->sql_column_exists($users_table, 'user_postreact_notify_mode')`.

---

## Maintaining this fork

Long-term workflow when a new upstream release lands:

1. `git fetch upstream`
2. `git checkout -b dpad/<new_version>h3 dpad/<previous>h3` (branch off
   the previous fork branch, not the new tag).
3. `git merge v<new_version>` — both sides diverge from the same base,
   so this is a clean 3-way merge. Conflicts land in the files both
   sides touched: `event/main_listener.php`, `styles/all/theme/ajax_call.js`,
   `styles/prosilver/theme/main.css`, `controller/*_controller.php`,
   `language/en/common.php`, `composer.json`.
4. Resolve each conflict by keeping the fork's version where it
   supersedes upstream (e.g. our page-scoped batch loader in
   `main_listener` already does what upstream's per-post batching does),
   and folding upstream's genuinely new features back in (new config
   keys, template restructures, security hardening in `ajax_call.js`).
5. Add a fork migration `install_data_<version>h3` depending on the
   newest upstream migration, bump `composer.json` to `<version>h3`,
   and refresh the migration-ordering section above.
6. Re-tag `v<new_version>h3` and rebuild the dist zip.

Anything cleanly upstream-able (the visible-reacted UI is the
likeliest candidate) should be opened as a PR against
`sebolp/postreact` to shrink the diff we carry over time.
