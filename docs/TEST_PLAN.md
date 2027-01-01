# Test plan

Tester: ______  Date: ______  Plugin version: ______  Moodle: ______  PHP: ______  Database: ______  Browser: ______

Copy this file before you tick anything. The numbers of the cases stay the same; new cases get new numbers.

## Setup

- A test site with Moodle 4.5 to 5.3 on PostgreSQL, MariaDB or MySQL. Never use a production site: the script below creates accounts.
- *Site administration > Development > Debugging*: level DEVELOPER, messages displayed.
- The [Lumina Filter](https://github.com/Fliega/moodle-filter_lumina) and the
  [Lumina Course Format](https://github.com/Fliega/moodle-format_lumina) for the cases that name them.

```bash
php mod/lumina/tests/fixtures/real_course.php --learners=60 --pictures=320 --password='choose one'
```

In Moodle 5.1 and later the path starts with `public/`. The script prints the addresses and names. It is only in the
repository, not in the ZIP file of a release. Each run creates another course: LUMINA1, LUMINA2 and so on.

## Test data

`N` stands for the number of the course, for example `lumina1teacher` in the course LUMINA1.

| What | Details |
| --- | --- |
| "Light and shadow" | Shared gallery, 30 pictures, likes, 12 notes with answers on the picture "Harbour 1" |
| "Peer reviews" | Reviews and approval, one picture of each learner, half of the learners have reviewed; one picture is rejected, some wait |
| "Blind exhibition" | Names hidden for 20 days, grade from stars |
| "Archive <2026>" | 320 pictures, separate groups |
| `luminaNteacher` | Teacher who edits |
| `luminaNtutor` | Teacher who does not edit, member of the first group |
| `luminaNlearner1` to `luminaNlearner60` | Learners, ten in each of six groups |

Titles and names contain `<b>`, `&`, quotation marks, Chinese and Arabic letters on purpose. They have to appear as written.

For uploads, take three photos from a phone (one held upright, one lying, one with location switched on), a PNG file with a
transparent background, a WebP file, a text file renamed to `.jpg`, and an SVG file.

## Automatic tests

```bash
vendor/bin/phpunit --testsuite mod_lumina_testsuite
vendor/bin/phpunit --testsuite mod_lumina_testsuite --filter test_separate_groups
php admin/tool/behat/cli/run.php --tags=@mod_lumina
php admin/tool/behat/cli/run.php --tags=@mod_lumina --name="Names stay hidden in a blind exhibition"
```

The tests of the JavaScript need only Node 22.15 or newer, no Moodle and no other package. From the folder of the plugin, in a clone
of the repository:

```bash
node --test 'tests/js/*.test.mjs'
```

All tests pass without skipped tests. On Moodle 5.x, PHPUnit reports deprecations about annotations in comments. Moodle 4.5
still needs these annotations. Style checks run with `moodle-plugin-ci`, as in `.github/workflows/ci.yml`.

## Short round (about 15 minutes)

- [ ] TP-01 Add a *Lumina gallery* with only a name. The page says that there are no pictures yet.
- [ ] TP-02 As a learner, drop two photos on *Add pictures*, enter titles, upload. Both are on the wall without a reload.
- [ ] TP-03 Open a picture, zoom with the wheel, go to the next one with the arrow key, close with Escape.
- [ ] TP-04 Pin a note. Somebody else sees it at the same place and answers.
- [ ] TP-05 Like a picture. The number is still there after a reload.
- [ ] TP-06 Search for a word of a caption, then choose a tag.
- [ ] TP-07 Switch to *One by one* and back.
- [ ] TP-08 In "Peer reviews", choose *Review the next picture*, give four stars and a comment.
- [ ] TP-09 As teacher, approve one picture and reject one with a reason.
- [ ] TP-10 In "Blind exhibition", a learner sees no name of others anywhere on the page.
- [ ] TP-11 Open "Light and shadow" on a phone or 390 pixels wide. Nothing is cut off.
- [ ] TP-12 Duplicate a gallery. The copy has the settings and no pictures.

## Adding pictures

- [ ] TP-20 Photo of a phone held upright: it stands upright on the wall and in the large view. *Automatic: test_orientation*
- [ ] TP-21 Photo with location: download the picture from the large view and look at its data. There is no place in it.
      *Automatic: test_strip*
- [ ] TP-22 The same photo in a gallery with *Remove the place from pictures* switched off. The upload panel warns.
- [ ] TP-23 Text file named `.jpg`, SVG, GIF: refused with a reason. The other files in the row can still be sent.
- [ ] TP-24 PNG with transparent background: no black areas.
- [ ] TP-25 Remove one of three chosen files before the upload. Two are sent.
- [ ] TP-26 *Pictures per learner* is 2: the third file is refused before the upload, and in a second tab by the server.
      *Automatic: test_limit*
- [ ] TP-27 Two files with *Show these two as before and after*: one card with a divider.
- [ ] TP-28 Upload without an image description: the author is reminded, others see nothing of it.
- [ ] TP-29 Switch off the network during an upload of three files. The page says which ones did not arrive; after switching it on
      again, *Upload* sends only those.
- [ ] TP-30 Log out in another tab, then upload. The page says that the session has ended and keeps the texts. Log in again in the
      other tab, come back and choose *Upload*: the pictures arrive.
- [ ] TP-31 The same, but somebody else logs in. The page does not save anything in their name.
- [ ] TP-32 After the first upload, the course index shows the gallery as done without a reload of the course.
- [ ] TP-33 Screenshot 1080 x 20,000 with *full size*: stored whole. *Automatic: test_very_tall*
- [ ] TP-34 Before/after, network off after the first file, *Upload* again: one card with a divider. *Automatic:
      uploader.test.mjs*
- [ ] TP-35 JPEG with a place, last fifth cut off: refused, or stored without the place. *Automatic: test_damaged_photo*

## Looking and talking

- [ ] TP-40 The title `x onfocus=alert(1) autofocus` and the name `<b>Ann</b>` appear exactly like this on the wall, in the large
      view and in the question before deleting. *Automatic: templates_test*
- [ ] TP-41 Before and after: the divider moves with the mouse, by touch and with the arrow keys.
- [ ] TP-42 Slideshow: changes every six seconds and stops when a note is written.
- [ ] TP-43 Pin a note only with the keyboard. *Automatic: gallery.feature*
- [ ] TP-44 Write a note and close the view without saving. The page asks before the text is discarded.
- [ ] TP-45 Delete a note with answers: the answers go with it.
- [ ] TP-46 *Copy link*: it opens the same picture for somebody else, and says so if they may not see it.
- [ ] TP-47 *Show more* at the end of "Archive": no picture twice, none missing.
- [ ] TP-48 Picture of a deleted account: "Former participant". *Automatic: test_deleted_person*
- [ ] TP-49 Begin an answer, *Reply* at another note: the page asks, *Cancel* keeps the text. *Automatic: review.feature*
- [ ] TP-50 Place a pin, write, move the pin: the text stays. *Automatic: large.test.mjs*
- [ ] TP-51 Write a note, log out and in again in another tab, *Save*: stored once. *Automatic: gallery.feature*
- [ ] TP-52 Slideshow, *Delete*, wait ten seconds, agree: the picture of the question is gone, no other. *Automatic:
      large.test.mjs*
- [ ] TP-53 Double click on the heart: one like. *Automatic: gallery.test.mjs*
- [ ] TP-54 Author unenrolled: picture and notes stay readable in an open gallery. *Automatic: test_person_who_left*

## Reviews and grades

- [ ] TP-60 A review with fewer than 15 letters or without stars is refused, and the text stays. *Automatic: test_bad_review*
- [ ] TP-61 The own picture cannot be reviewed.
- [ ] TP-62 *Review the next picture* offers those with the fewest reviews first. *Automatic: test_to_review*
- [ ] TP-63 Grade for taking part: full points after picture, approval and last review, not before. *Automatic: test_grade_participation*
- [ ] TP-64 Grade from stars: 4 and 5 stars give 90 of 100. *Automatic: test_grade_peer*
- [ ] TP-65 The teacher rejects a picture that was reviewed. The review stops counting for its writer.
- [ ] TP-66 A learner sees the reviews of the own pictures only.
- [ ] TP-67 Author corrects a reviewed picture: the reviewer keeps the points. *Automatic: test_review_of_a_changed_picture*

## Teacher

- [ ] TP-70 A learner changes an approved picture. It waits for approval again. *Automatic: test_approval*
- [ ] TP-71 The number at *To approve* goes down with each decision.
- [ ] TP-72 Tutor of one group in "Archive": only pictures of this group, and no other after changing the number in the address.
- [ ] TP-73 Learner in no group: only own pictures and those of teachers. *Automatic: test_separate_groups*
- [ ] TP-74 Blind exhibition: the names appear at the chosen time.
- [ ] TP-75 Change a gallery with reviews to a shared one: grades disappear. Change it back: they return.
- [ ] TP-76 Reset the course with *Delete all pictures*: pictures, files and grades are gone. *Automatic: test_reset*
- [ ] TP-77 Back up "LUMINAN" with users and restore it as a new course. Pictures, pairs, notes and reviews are complete.
      *Automatic: test_course*
- [ ] TP-78 Drafts: allow them for the site and the gallery, upload a picture with title and caption, run the ad hoc tasks. The
      author sees the draft, others do not.
- [ ] TP-79 Separate groups: a learner sees the own group and the teacher's example; the teacher chooses a group. *Automatic:
      gallery.feature*
- [ ] TP-80 *Reject* with a reason, network off: the window stays open with the reason. *Automatic: gallery.test.mjs*

## Refused access

- [ ] TP-90 Address of a picture file of a waiting picture, opened by another learner: not found.
- [ ] TP-91 Address of a picture file after logging out: login page.
- [ ] TP-92 Guest: can look if the course allows it, but sees no buttons to like, write or upload. *Automatic: gallery.feature*
- [ ] TP-93 Hidden gallery: learners cannot open it, and their old links to pictures do not work.
- [ ] TP-94 `mod_lumina_fetch_items` with a group of hidden members: same list as without. *Automatic: test_chosen_group*
- [ ] TP-95 File address with the number of a picture of another gallery: not found. *Automatic: test_pluginfile_elsewhere*

## Privacy

- [ ] TP-100 Data request for a learner: own pictures, notes, likes and reviews are in it, nothing of others. *Automatic: test_export*
- [ ] TP-101 Deleting the data of a learner removes pictures with their files.

## Appearance

- [ ] TP-110 Wall, large view, upload panel and settings at 390, 768, 1366 and 1920 pixels: no text cut off, nothing overlaps.
- [ ] TP-111 The same pages in dark mode (Moodle 5.3).
- [ ] TP-112 The same pages in Arabic or Hebrew: panel and menus are on the other side, *previous* is on the right, the left arrow key goes
      on, pictures and pins stay in their place, and the divider follows the finger.
- [ ] TP-113 With *less motion* set in the operating system, cards and pictures appear without movement.
- [ ] TP-114 Before and after in a text, both pictures with a width and no height: the comparison has the proportions of the picture, in the text and in the large view.

## Real test

The trial with a full course uses the script above with 60 learners and 320 pictures in the archive. It counts as passed if:

- all pages open without a message of PHP or an error in the browser console, for teacher, tutor, learner and guest
- the archive opens in less than two seconds and *Show more* works to the end
- the number of database queries for a page does not depend on the number of pictures
- the course can be backed up and restored, and the copy has the same number of pictures, notes and reviews
- a server that refuses, does not answer, answers with error 503 or has ended the session never loses a written text

### Figures of version 1.0.0

Measured on 31 December 2026 with Moodle 4.5 and 5.3 on PostgreSQL 17, PHP 8.3, in containers on a laptop, one person at a time.

| What | Moodle 4.5 | Moodle 5.3 |
| --- | --- | --- |
| Shared gallery, 30 pictures, learner | 0.19 to 0.38 s | 0.23 to 0.35 s |
| Archive, 320 pictures, learner of one group | 0.19 to 0.29 s | 0.19 to 0.45 s |
| Archive, teacher | 0.21 to 0.31 s | 0.22 to 0.32 s |
| Database queries for a list of 60 pictures | 7 | 7 |
| Backup of the course, restore as a new course | 3.5 s, 14.3 s | 3.7 s, 6.0 s |
| Message when a server does not answer | not measured | 30 s, for an upload 60 s |

## Tracing a bug

- *Site administration > Development > Debugging*: level DEVELOPER, messages displayed. Reload the page and look at its foot.
- Browser console and network tab. Web services answer with a text even if they fail.
- *Site administration > Reports > Logs*: uploads, decisions, notes and reviews are events.
- Tables `lumina_items` (`status`, `foreveryone`), `lumina_hotspots`, `lumina_reactions`. A picture that somebody misses usually waits
  for approval or belongs to another group.
- No draft after an upload: look at *Tasks > Ad hoc tasks* for `suggest_metadata`.

A bug report needs the versions of plugin, Moodle, PHP and database, the browser, the role, the steps, and what you expected.
