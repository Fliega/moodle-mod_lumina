# Changelog

All changes that matter for users and developers. The format follows [Keep a Changelog](https://keepachangelog.com/).

## 1.0.2

- Learners could find out who is in a group with hidden members by changing the group in the address. Only groups of the own
  menu are accepted now.
- With separate groups, learners see the pictures of the teacher again, as the documentation says.
- *Mine* shows the own pictures also when another group is chosen.
- The answer of a teacher to a note of another group is no longer counted for learners who cannot see that note.
- Reviewers keep points and completion when the author corrects a picture that waits for approval again.
- Very tall screenshots are stored. They were refused as damaged.
- After a new login in another tab, two requests at the same time both work. The second one said that the session had ended.
- A double click on the heart no longer takes the like back.
- A note that is being written stays when the pin is moved, when another note is deleted or answered, or when a review is
  saved.
- The reason for a rejection stays in its window when the connection breaks.
- The slideshow stops behind a question, so that *Delete* removes the picture of the question and no other.
- Before and after stay a pair when the upload was interrupted.
- After a picture was deleted, the arrow goes on to those that are not loaded yet.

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
