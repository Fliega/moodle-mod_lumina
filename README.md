<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Lumina Gallery. Not somewhere below. Right on the picture. A photograph of a ridge at dawn has note 1 on the sun and note 2 on a slope. The teacher writes: the sun sits on the right third, the eye starts here."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-mod_lumina/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="#one-activity-three-ways-to-look"><img src="docs/images/button-blind.svg" width="168" alt="Blind exhibitions"></a>
</p>

"The light on the left is too hard." Which light? In a forum you have to describe the place. In this Moodle activity you click on it.
Learners drop their pictures on a page, the class sees them as a wall, and each note sits on the point it is about.

### One activity, three ways to look

| | Learners | Names |
|---|---|---|
| **Shared gallery** | add pictures, like them, pin notes | visible |
| **Gallery with reviews** | also give one to five stars and a comment to a set number of pictures; those with few reviews come first | visible |
| **Blind exhibition** | judge the picture, not the person | hidden until a date you choose, with camera settings and groups |

You can approve pictures before others see them, and take a grade from taking part or from the stars.

<img src="docs/screenshots/gallery.png" width="440" alt="Picture wall of a photography course with search, tags and large previews">

<details>
<summary><b>What happens to the photo of a learner?</b> It stays in your Moodle, and the place it was taken is removed.</summary>

<br>

Large pictures are made smaller in the browser before the upload. Location data is removed from the file, unless you allow it for a
gallery. The address of a picture does not open for somebody who may not see it.

Drafts of tags and image descriptions are off by default. If you allow them, the title and the caption go to the AI provider of your
Moodle. The picture itself is not sent.

</details>

<details>
<summary><b>Limits</b>: pictures only, no video, and "blind" is not perfect</summary>

<br>

JPEG, PNG and WebP, up to 50 megapixels, 500 pictures for each person. In a blind exhibition somebody can still recognise a picture
by what it shows, and its address can hint at the order in which pictures arrived. If a course has fewer learners than reviews are
required, nobody can finish. The Moodle App opens the activity in the browser.

</details>

**Goes with it, if you like:** the [Lumina Filter](https://github.com/Fliega/moodle-filter_lumina) shows pictures of a gallery in a page, a
book or a forum post. The [Lumina Course Format](https://github.com/Fliega/moodle-format_lumina) puts the newest ones on the course page.

**Install:** Moodle 4.5 to 5.3. Upload the [ZIP](https://github.com/Fliega/moodle-mod_lumina/releases) under *Site administration >
Plugins > Install plugins*, then add the activity *Lumina gallery* to a course. It needs no other plugin and no outside account.

## Quality

<details>
<summary>99 unit tests, and a course with 60 learners and 470 pictures. Not tried on real phones or with a full class at once.</summary>

<br>

| What | How much (version 1.0.2; the rows marked * were measured with 1.0.0) |
|---|---|
| Unit tests | 99 tests with 394 checks, Moodle 4.5 and 5.3, each on PostgreSQL and MariaDB |
| Browser tests | 13 scenarios with 222 steps in Chrome on Moodle 4.5 and 5.3, with accessibility checks; in Firefox with version 1.0.1 |
| JavaScript | 51 tests of the scripts of the page with Node, among them slow, silent and refusing servers |
| Accessibility * | Automatic WCAG 2.2 AA checks of wall, large view and reviews, within the browser tests |
| Trial with a full course * | 60 learners, four galleries with 470 pictures, on Moodle 4.5, 5.0 and 5.3 |
| Speed in this trial * | Pages open in 0.2 to 0.5 seconds for one person (Moodle 4.5 and 5.3). A list needs 7 to 13 database queries, for 24 pictures as well as for 60 |
| Backup * | Course of the trial saved and restored: all pictures, notes, reviews and grades in the copy |
| Failures * | Server refuses, answers with error 503, does not answer, session ended, somebody else logged in: no text lost |
| Access * | Changed addresses and numbers tried as a learner of another group and without login |
| Drafts of tags * | Local model qwen2.5 with 7 billion parameters, texts in two languages and one with a planted instruction |
| Appearance * | Looked at from 390 to 1920 pixels wide, in light and dark mode and in a language written from right to left, and with the Classic theme of Moodle 4.5 |

Safari was tried with its engine WebKit only. Not tested: real phones and tablets, a screen reader used by a person, and a full
class at the same moment. The [test plan](docs/TEST_PLAN.md) has the cases for a trial on your own site.

</details>

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Upgrading](UPGRADING.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | [GPL v3 or later](LICENSE), by [Fliega](http://fliega.com), no warranty
