# Listing for the Moodle plugins directory

## Name

Lumina Gallery

## Short summary

Photo gallery activity for Moodle: learners share pictures on a masonry wall, pin notes to a point of an image, and give peer reviews with stars. With blind exhibition, approval, groups and grades.

## Description

Lumina Gallery is a Moodle activity for courses in which people look at pictures: photography, design, art, architecture, biology, medicine, field trips. Learners drop their images on the page, and everybody can browse, search and discuss them in a large view.

### Three kinds of gallery

- Shared gallery: add pictures, like them and pin notes to them
- Peer review: one to five stars and a written comment for a set number of pictures. Pictures with few reviews are offered first, so all authors get about the same number
- Blind exhibition: a random number instead of the name, until a date you choose

### What learners can do

- Upload several JPEG, PNG or WebP files at once. Large photos are made smaller in the browser first, which helps on slow connections
- Pin a note to the exact point of a picture, and answer the notes of others
- Compare before and after with a divider between two pictures
- Zoom, start a slideshow, and see camera settings such as aperture and shutter speed
- Search by words and tags

### What teachers can do

- Approve pictures before others see them, and give a reason when rejecting one
- Grade participation, or use the stars of the peer reviews as the grade
- Set completion by uploading a picture and writing all reviews
- Work with separate or visible groups, course reset, backup and duplication

### Examples

- Photography: weekly assignment with peer critique
- Architecture: before and after pictures of a renovation
- Biology: finds of an excursion, with notes on the features of a species
- Art: anonymous exhibition at the end of term

### The Lumina suite

Lumina Gallery (mod_lumina) is one of three plugins that fit together. Each has its own page in this directory.

- Lumina Course Format (format_lumina): a course page with a banner, progress and a picture card for each section. Optional. Its cards show the newest pictures of your galleries. https://github.com/Fliega/moodle-format_lumina
- Lumina Filter (filter_lumina): galleries inside of pages, books, labels and forum posts. Optional. It shows pictures of a gallery in any text of the course. https://github.com/Fliega/moodle-filter_lumina

### Quick start

1. Install the plugin and add the activity Lumina gallery to a course.
2. Choose the kind of gallery and the number of pictures for each learner.
3. Learners open the gallery and drop their files on the page.

### Permissions

By default, students and teachers add pictures, write notes and reviews. Teachers approve, change and delete pictures of others. Guests can look if the course allows it.

### Privacy and GDPR

The plugin stores what people add: pictures with title, caption, description and camera settings, notes, likes, stars and written reviews, each with its author. The place where a photo was taken is removed from the file, in the browser and again on the server. Each file is checked when it is requested, so a copied address does not open for people who may not see the picture. The Moodle Privacy API is implemented with export and deletion. The plugin loads nothing from other servers.

Teachers can allow drafts of tags and image descriptions. This is off by default and uses the AI provider set up in Moodle. Only title and caption are sent, never the picture, and the author decides whether to use the draft.

### Accessibility

All functions work with the keyboard, including pinning a note. Authors are reminded to describe their pictures. The main pages pass the automatic checks for WCAG 2.2 AA. An audit by a person has not been done yet.

### Limits

- Pictures only, no video, up to 50 megapixels each.
- In a blind exhibition, somebody can still recognise a picture by its content.
- The Moodle App opens the activity in the browser.

## Tags

photo gallery, image gallery, peer review, peer assessment, photography, annotation, portfolio, exhibition

## Links

- Source code: https://github.com/Fliega/moodle-mod_lumina
- Documentation: https://github.com/Fliega/moodle-mod_lumina#readme
- Issue tracker: https://github.com/Fliega/moodle-mod_lumina/issues
