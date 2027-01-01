# Lumina Gallery: reference

## Features

**Kinds of gallery**

- Shared gallery: add pictures, like them, pin notes to them
- Gallery with reviews: one to five stars and a written comment for a set number of pictures. Pictures with few reviews are
  offered first, so that all authors get about the same number
- Blind exhibition: a random number instead of the name, until a date you choose. Camera settings, groups and the order of
  arrival are hidden, too

**Looking at pictures**

- Wall without cropped pictures, or one by one in a row that is moved by touch, arrows or keys
- Large view with zoom, slideshow, camera settings and a link to each picture
- Before and after: two pictures under one divider
- Search in title, caption and tags; order by date, likes or title

![Large view of a mountain picture with numbered notes and the discussion beside it](screenshots/notes.png)

**Adding pictures**

- Several JPEG, PNG or WebP files at once, by dropping or choosing them
- Large pictures are made smaller in the browser before the upload, which helps on slow connections
- A picture without an image description can be uploaded, and its author is reminded to add one
- The place where a picture was taken is removed from the file. You can switch this off for a gallery that needs it

**For teachers**

- Approval before others see a picture, with a reason when you reject one
- Grade for taking part, or from the stars of others, with points or a scale
- Completion by uploading a picture and by writing all reviews
- Separate and visible groups, course reset, backup, restore and duplication
- Optional drafts of tags and image descriptions from the title and caption, see [Privacy](#security-and-privacy)

![Review form with stars and a comment beside the picture](screenshots/review.png)

## Usage

1. Add the activity *Lumina gallery* to a course and choose the kind of gallery.
2. Set how many pictures each learner may add, and whether you want to approve them first.
3. For galleries with reviews and blind exhibitions, set the number of reviews and how the grade is made.
4. Learners open the gallery, choose *Add pictures* and drop their files on the page.
5. Pictures that wait for you are under *To approve*.

To show pictures of a gallery in a page or a forum post, install the
[Lumina Filter](https://github.com/Fliega/moodle-filter_lumina). The gallery then offers the code to copy.

## Compatibility

| | |
| --- | --- |
| Component | `mod_lumina` |
| Install path | `mod/lumina` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL, MariaDB and MySQL 8.4 (tested) |
| Release | 1.0.2 (stable) |
| Dependencies | None |

The PHP extension GD is needed, as for Moodle itself. If it can write WebP, previews are stored in this smaller format.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `mod/lumina:addinstance` | Editing teacher, manager | Add the activity |
| `mod/lumina:view` | Everybody, guests included | Look at the gallery |
| `mod/lumina:upload` | Student, teacher, editing teacher, manager | Add pictures, change and delete the own ones |
| `mod/lumina:critique` | Student, teacher, editing teacher, manager | Like, pin notes, write reviews |
| `mod/lumina:moderate` | Teacher, editing teacher, manager | Approve, change and delete pictures of others, see hidden names |

## Security and privacy

- Each file is checked again when it is requested. An address that was copied does not open for somebody who may not see
  the picture.
- Pictures are recognised by their content, not by the name of the file. SVG is not accepted, because it can contain scripts.
- Location and other hidden data are removed on the server as well, so a changed browser cannot keep them by accident.
- Reviews are visible to the author of the picture and to teachers only.
- With separate groups, learners see pictures of their own group and of teachers. Somebody in no group sees their own.
- The Privacy API is implemented with export and deletion for pictures, notes, likes and reviews.
- Drafts of tags and image descriptions are off by default. If the site and the gallery allow them, the title and the caption
  of a new picture go to the AI provider set up in Moodle. The picture itself is not sent. The author decides whether to use
  the draft.

## Known limitations

- Pictures only, no video. One picture can have up to 50 megapixels and is stored with at most 2560 pixels on the longer
  side, unless the gallery allows full size.
- Up to 500 pictures and 40 notes on one picture for each person, 8 tags for each picture.
- In a blind exhibition, somebody can still recognise a picture by its content, and the address of a file can hint at the
  order in which pictures arrived.
- If a course has fewer learners than the number of reviews requires, nobody can finish all of them.
- The Moodle App opens the activity in the browser.
