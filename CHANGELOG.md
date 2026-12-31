# Changelog

All changes that matter for users and developers. The format follows [Keep a Changelog](https://keepachangelog.com/).

## 1.0.1

- A comparison of two pictures without known measures takes the proportions of the files. With only a width it shrank to a thin line.
- The large view of a picture from a text uses the size of the file, not the size in the text.

## 1.0.0

First release, for Moodle 4.5 to 5.3.

### Added

- Shared gallery, gallery with reviews, and blind exhibition with names hidden until a date
- Upload of several pictures at once, made smaller in the browser, with location and other hidden data removed
- Wall, row with depth, large view with zoom and slideshow, before and after
- Notes pinned to a point of a picture, answers, likes, and reviews with stars and comment
- Approval by teachers, groups, tags, search
- Grades for taking part or from the stars of others, completion by upload and reviews
- Optional drafts of tags and image descriptions, off by default, and the hook `describe_picture` for other plugins
- Backup, restore, duplication, course reset and Privacy API
