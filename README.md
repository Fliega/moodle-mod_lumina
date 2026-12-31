# Lumina Gallery for Moodle

An activity in which a class shares photographs and visual work, pins notes to the exact point of a picture, and reviews the
work of others.

[![CI](https://github.com/Fliega/moodle-mod_lumina/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-mod_lumina/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-mod_lumina?include_prereleases&label=release)](https://github.com/Fliega/moodle-mod_lumina/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [The Lumina suite](#the-lumina-suite) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Usage](#usage) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Picture wall of a photography course with search, tags and large previews](docs/screenshots/gallery.png)

## Overview

Learners drop their pictures on the page, add a title and say what can be seen. The pictures appear on a wall that everybody
can browse, search and open in a large view. There they talk about a picture where it matters: a note sits on the point it is
about, not in a list below.

One activity covers three situations: a shared wall, a gallery in which everybody reviews the work of others, and a blind
exhibition in which nobody sees whose picture it is.

Everything runs inside your Moodle site. The plugin loads nothing from other servers and needs no account elsewhere.

## The Lumina suite

Three plugins that fit together. Each one has its own repository and its own releases.

| Plugin | What it adds | With this plugin |
| --- | --- | --- |
| **Lumina Gallery** (`mod_lumina`) | Activity: shared picture walls, peer reviews, blind exhibitions | This plugin |
| [Lumina Course Format](https://github.com/Fliega/moodle-format_lumina) (`format_lumina`) | Course page with a banner, progress and a picture card for each section | Optional. Its cards show the newest pictures of your galleries. |
| [Lumina Filter](https://github.com/Fliega/moodle-filter_lumina) (`filter_lumina`) | Galleries inside of pages, books, labels and forum posts | Optional. It shows pictures of a gallery in any text. |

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

![Large view of a mountain picture with numbered notes and the discussion beside it](docs/screenshots/notes.png)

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

![Review form with stars and a comment beside the picture](docs/screenshots/review.png)

## Compatibility

| | |
| --- | --- |
| Component | `mod_lumina` |
| Install path | `mod/lumina` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL, MariaDB and MySQL 8.4 (tested) |
| Release | 1.0.0 (stable) |
| Dependencies | None |

The PHP extension GD is needed, as for Moodle itself. If it can write WebP, previews are stored in this smaller format.

## Quality

| What | How much (version 1.0.0) |
| --- | --- |
| Unit tests | 91 tests with 355 checks, on Moodle 4.5, 5.0 and 5.3, each with PostgreSQL, MariaDB and MySQL 8.4 |
| Browser tests | 8 scenarios with 123 steps, on Moodle 4.5 and 5.3 in Chrome and Firefox, and on 5.0 in Chrome |
| Accessibility | Automatic WCAG 2.2 AA checks of wall, large view and reviews, within the browser tests |
| Trial with a full course | 60 learners, four galleries with 470 pictures, on Moodle 4.5, 5.0 and 5.3 |
| Speed in this trial | Pages open in 0.2 to 0.5 seconds for one person (Moodle 4.5 and 5.3). A list needs 7 to 13 database queries, for 24 pictures as well as for 60 |
| Backup | Course of the trial saved and restored: all pictures, notes, reviews and grades in the copy |
| Failures | Server refuses, answers with error 503, does not answer, session ended, somebody else logged in: no text lost |
| Access | Changed addresses and numbers tried as a learner of another group and without login |
| Drafts of tags | Local model qwen2.5 with 7 billion parameters, texts in two languages and one with a planted instruction |
| Appearance | Looked at from 390 to 1920 pixels wide, in light and dark mode and in a language written from right to left, and with the Classic theme of Moodle 4.5 |

Safari was tried with its engine WebKit only. Not tested: real phones and tablets, a screen reader used by a person, and a full
class at the same moment.
The figures come from test sites and do not replace a trial on your own site. The [test plan](docs/TEST_PLAN.md) describes the
cases and the test data.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-mod_lumina/releases) and upload it under
   *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to `mod/lumina` (`public/mod/lumina` in
   Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.

There is one site setting: whether teachers may switch on drafts of tags and image descriptions. It is off after the
installation.

## Usage

1. Add the activity *Lumina gallery* to a course and choose the kind of gallery.
2. Set how many pictures each learner may add, and whether you want to approve them first.
3. For galleries with reviews and blind exhibitions, set the number of reviews and how the grade is made.
4. Learners open the gallery, choose *Add pictures* and drop their files on the page.
5. Pictures that wait for you are under *To approve*.

To show pictures of a gallery in a page or a forum post, install the
[Lumina Filter](https://github.com/Fliega/moodle-filter_lumina). The gallery then offers the code to copy.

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

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md), [developer guide](docs/DEVELOPER.md), [test plan](docs/TEST_PLAN.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)
- Notes on upgrades: [UPGRADING.md](UPGRADING.md)

## License

Copyright 2026 [Fliega](http://fliega.com). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
