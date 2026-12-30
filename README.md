# PureWiki Page Feedback Extension

Adds a like button or a "Was this page helpful?" rating to the pages of your wiki.

> [!NOTE]
> The counts are a rough indicator, not a secure poll. Visitors can vote again after clearing their browser data.

## Table of Contents

- [Features](#features)
- [Installation](#installation)
- [Usage](#usage)
- [Data & Privacy](#data--privacy)
- [Limits](#limits)
- [File Structure](#file-structure)
- [License](#license)
- [Author](#author)

## Features

- **Heart or Rating**: Choose between a like button and a "Was this page helpful?" rating with yes and no.
- **Position**: Show the feedback below the H1 or at the end of the page.
- **Changeable Votes**: Visitors can change or remove their vote.
- **Public Counts**: Show the counts to all visitors or only to admins.
- **Results**: Lists the 100 pages with the most votes in the settings.
- **Page Settings**: Hide the feedback on single pages.
- **Multilingual**: English and German texts. All languages of a page share the same counts.

## Installation

Requires PureWiki 0.3.7 or higher.

1. Copy the `page-feedback` folder into your PureWiki `extensions/` directory.
2. Log into your PureWiki Admin Dashboard (`/dashboard`).
3. Navigate to **Settings** -> **Extensions**.
4. Find "Page Feedback" in the list and click the toggle switch to activate it.

## Usage

After activation, the feedback is shown on all pages.

### Global Settings
The "Page Feedback" tab in the settings contains the feedback type, the position, the visibility of the counts and the results. Pages without an H1 always show the feedback at the end.

### Page Settings
Enable "Hide feedback on this page" to remove it from a single page. If it is hidden in the default language, it is hidden in all languages.

### Reset Votes
Delete the `feedback.json` in the folder of the page.

## Data & Privacy

- **Votes**: Saved in `feedback.json` in the page folder, so they stay with the page when it is moved or renamed. These files are not removed when the extension is uninstalled.
- **Browser**: No cookies are used. The `localStorage` contains the own vote and a random token to change or remove it. Only the hash of the token is saved on the server.
- **IP Address**: Only a salted hash is saved in `cache/page-feedback-limits.json` to limit the number of votes. The file is replaced with the first vote after 10 minutes.

## Limits

- 30 votes per IP address in 10 minutes, changes included. Behind a reverse proxy that doesn't pass on the visitor address as `REMOTE_ADDR`, all visitors share this limit.
- The last 1000 votes of a page can be changed or removed. Older votes still count.

## File Structure

- `meta.json` - Core metadata (ID, version, author).
- `extension.php` - Registers all hooks.
- `feedback.php` - Page lookup, vote storage, rate limit and the HTML of the buttons.
- `api.php` - API actions for votes, counts, settings and results.
- `settings.php` - The settings tab in the admin dashboard.
- `assets/` - CSS and JS for the frontend.
- `lang/` - Translations (`en.json`, `de.json`).

## License

This project is licensed under the GNU Affero General Public License v3.0 (AGPLv3). See the [LICENSE](LICENSE) file for details.

## Author

- [Oliver Weinhold](https://oliverweinhold.de/)
