# Developer guide

Lumina Gallery is an activity module. Learners upload pictures, others look at them, pin notes to them and review them. The
page of a gallery is drawn by the server once; after that, `amd/src/gallery_controller.js` loads and changes everything through
web services. Other plugins can show pictures of a gallery with `mod_lumina\output\embed`; the
[Lumina Filter](https://github.com/Fliega/moodle-filter_lumina) and the
[Lumina Course Format](https://github.com/Fliega/moodle-format_lumina) do that.

## Where things are

| Path | What is in it |
| --- | --- |
| `view.php`, `index.php`, `upload.php` | Page of a gallery, list of galleries in a course, target of the upload |
| `classes/local/gallery.php` | One gallery as one person sees it. Everything starts here: `gallery::from_cmid()` |
| `classes/local/access.php` | Which pictures and notes this person may see, as SQL. The only place with these rules |
| `classes/local/feed.php` | Lists of pictures with everything the page needs, in a fixed number of queries |
| `classes/local/items.php` | Adding, changing, approving and deleting pictures |
| `classes/local/hotspots.php`, `reactions.php` | Notes with answers; likes and reviews |
| `classes/local/progress.php` | Grade and completion of a person, worked out from pictures and reviews |
| `classes/local/media_processor.php`, `metadata_stripper.php`, `exif_parser.php` | Work on picture files |
| `classes/external/` | Web services. They check access and call the classes above |
| `classes/output/` | Data for the templates |
| `amd/src/` | Scripts, one module for each part of the page |

`access` answers "may this person see it", `gallery::can_take_part()` answers "may they do something". A guest can hold a
right through a badly set role, so `can_take_part()` refuses guests in any case.

## The way of a picture

1. `uploader.js` reads the camera settings with `exif.js`, draws the picture smaller on a canvas and sends it to `upload.php`
   together with the texts. Files go one after the other, so a slow line is not shared by ten uploads.
2. `upload.php` checks login, session key and rights.
3. `media_processor::process()` looks at the content of the file, turns the picture upright, removes hidden data and writes four
   files: `image`, `stage` (1600 pixels wide), `medium` (960) and `thumb` (480). These names are also the file areas.
4. `items::add()` takes a lock for the person, so that two tabs cannot both use the last free place. Then it writes the row,
   stores the files, triggers `item_created`, and calls `progress::changed()`.
5. `feed::single()` returns the picture in the form in which all lists have it, and the page puts the card in its place.

The browser makes pictures smaller to save time. Nothing relies on it: the server does the same work again with every file.

## States of a picture

| `lumina_items.status` | Seen by | How it gets there |
| --- | --- | --- |
| 0 `PENDING` | Author, teachers | Upload or change by a learner while the gallery needs approval |
| 1 `APPROVED` | Everybody the groups allow | Upload without approval, upload by a teacher, or `items::moderate()` |
| 2 `REJECTED` | Author, teachers | `items::moderate()`, with a reason in `moderationnote` |

Only approved pictures can be liked, reviewed and discussed. When a picture is rejected later, its reviews stay in the table
but stop counting for the people who wrote them, so grades can go down again.

## Tables

- `lumina`: a gallery and its settings
- `lumina_items`: a picture. `foreveryone` marks pictures of teachers, which all groups see. `compareitemid` points to the
  picture that is shown as "before". `blindcode` is the random number that replaces the name in a blind exhibition
- `lumina_hotspots`: a note with its place in percent, or an answer (`parentid`)
- `lumina_reactions`: a like or a review (`reactiontype`)

Tags are stored as `,sea,night,`. The commas at both ends make it possible to find a whole tag with one `LIKE`.

## Blind exhibitions

`gallery::hides_names()` is the switch. `feed` then leaves out the name, the profile and the camera settings, sorts by
`blindcode` and refuses the filter by group. If you add a field to the feed, ask first whether it gives the author away.

## Web services

| Function | Use |
| --- | --- |
| `mod_lumina_fetch_items` | Page of a list, or one picture |
| `mod_lumina_toggle_reaction` | Like, or save a review |
| `mod_lumina_get_hotspots` | Notes and reviews of a picture |
| `mod_lumina_manage_hotspot` | Add, answer, change or delete a note |
| `mod_lumina_moderate_item` | Approve or reject |
| `mod_lumina_delete_item` | Delete a picture |
| `mod_lumina_dismiss_suggestion` | Discard a draft |

Texts leave the services as plain text. Templates escape them with `{{ }}`. Never put a language string that contains data into
an HTML attribute: the string can bring its own quotation marks. `tests/output/templates_test.php` renders every template with
hostile texts and fails if one of them adds an attribute.

## Events

`item_created`, `item_updated`, `item_deleted`, `item_moderated`, `hotspot_created`, `hotspot_deleted` and `critique_submitted`,
besides the usual events for viewing.

## Drafts of tags and descriptions

`ai_tagger::queue()` starts the task `suggest_metadata` after an upload if the site and the gallery allow it. The task first
offers the hook `mod_lumina\hook\describe_picture`. A plugin that can recognise pictures answers with
`$hook->set_answer('A red kite', ['kite', 'sky'])`. Without an answer, the AI provider of Moodle gets title and caption. The
result is stored in `lumina_items.suggestion` until the author uses or discards it.

## Showing pictures elsewhere

```php
$gallery = \mod_lumina\local\gallery::from_cmid($cmid);
$embed = \mod_lumina\output\embed::from_gallery($gallery, \mod_lumina\output\embed::MASONRY, ['limit' => 6]);
echo $PAGE->get_renderer('mod_lumina')->render($embed);
```

Check before that the person can open the activity (`$cm->uservisible` and `mod/lumina:view`). The class only applies the rules
inside of the gallery.

## Building and testing

After a change in `amd/src`, run `grunt amd` in the plugin folder and commit `amd/build` as well. Tests are described in the
[test plan](TEST_PLAN.md):

```bash
vendor/bin/phpunit --testsuite mod_lumina_testsuite
php admin/tool/behat/cli/run.php --tags=@mod_lumina
```

## Where to start

- **A new field for pictures:** `db/install.xml` and `db/upgrade.php`, `items::clean()`, `feed::export_item()`,
  `external\base::item()`, `form\item_form`, the backup step, and the privacy provider.
- **A new kind of response:** `reactions.php`, and `progress.php` if it counts for the grade.
- **A new layout for embeds:** `output\embed::LAYOUTS`, a template, and `amd/src/embed.js`.

## Traps

- Moodle turns style sheets around for languages that are written from right to left, but not `clip-path`, `transform` or styles set
  by a script. Everything that is tied to a point of a picture therefore has `/* rtl:ignore */` in `styles.css`. Try new parts
  of the large view with such a language, not only with `dir="rtl"` in the browser tools: that shows a different result.
- A page keeps the key of its session. When people log in again in another tab, the key is a new one. `util.withSession()`
  gets it and repeats the request, but only for the same person. Requests outside of `util.call()` have to go through it.
- `upload.php` must not close the session early. An upload can complete the activity, and Moodle notes that in the session for
  the course index.
- `groups_get_activity_groupmode()` can return a string. `access` casts it; a comparison with `===` fails without the cast.
- Somebody in no group sees nobody else, not everybody. `access::members_sql()` has a branch for it.
- `mod_lumina\local\embed_decode_rule` changes codes of the filter during backup, even if the filter is not installed.
- Photos of phones are stored lying on their side with a note about the direction. The note is removed with the other hidden
  data, so the pixels have to be turned before.
