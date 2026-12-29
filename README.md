# TAAS Loan Program

[![CI](https://github.com/The-Albuquerque-Astronomical-Society/taas-loan/actions/workflows/ci.yml/badge.svg)](https://github.com/The-Albuquerque-Astronomical-Society/taas-loan/actions/workflows/ci.yml)

A WordPress plugin that runs the [Telescope Loan Program](https://taas.org/telescope-loan-program/) for **The Albuquerque Astronomical Society (TAAS)**.

TAAS lends telescopes, large binoculars, premium eyepieces and accessories to its members free of charge. This plugin lets members browse the equipment and request a loan on the TAAS website, and lets loan volunteers track what's out, who has it, and when it came back.

## How the loan program works

- **Anyone** visiting the site can browse all the equipment and see whether each item is in or out.
- **Members** log in to check out an item.
- The **Telescope Loan Program Manager (LPM)** handles requests, pickups and returns.

### Loan rules

- **Loan length:** a member can keep the equipment for **at least 30 days**.
- **After 30 days:** the member returns it when the LPM asks. If the LPM doesn't ask, they can keep it as long as they like.
- **Returning early:** a member can contact the LPM at any time to arrange a return.
- **Late returns:** there are no late fees or penalties.
- **Damage:** if equipment is damaged, the borrower contacts the LPM to arrange a repair. The borrower pays for the repair if they caused the damage.

It's based on the [Sharing Club](https://wordpress.org/plugins/sharing-club/) plugin by Manu Z. (netdelight).

## What it does

**For members**
- Browse the equipment by category (Telescopes, Premium Eyepieces, Accessories)
- See whether an item is available or already requested
- Request an item from its page
- Rate and review equipment they've borrowed (optional)

**For loan volunteers (admins)**
- Add equipment with photos, descriptions and categories
- Get an email when a member requests an item
- See every loan: who borrowed what, when it went out, when it's due back, and whether it's out, returned or damaged
- Add private notes to an item (e.g. serial number, storage spot) or to a loan (e.g. "returned with missing lens cap")

## Requirements

- WordPress 7.1 or later
- PHP 7.4 or later
- A theme that supports featured images, so equipment photos show up in the list

## Installation

1. Download `taas-loan-x.y.z.zip` from the [latest release](https://github.com/The-Albuquerque-Astronomical-Society/taas-loan/releases/latest).
2. In the WordPress admin, go to **Plugins > Add New > Upload Plugin**, upload the zip, and activate **TAAS Loan Program**. (To update, upload the new zip and choose **Replace current with uploaded**.)
3. Go to **Settings > TAAS Loan Program** and choose your options (see below).

## Setting up the equipment list

1. The plugin adds three categories for you. Change them, or add more, at **TAAS Loan Program > Categories**:
   - Telescopes
   - Premium Eyepieces
   - Accessories
2. Go to **TAAS Loan Program > Add package** for each piece of equipment:
   - **Title:** the item name (e.g. "8-inch Dobsonian")
   - **Description:** what's included, how to set it up, any care tips
   - **Featured image:** a photo of the item
   - **Package Number:** the item's number, shown on **All packages** and its item page. Imported items already have their Vik Rent Items ID
   - **Excerpt:** a private note for volunteers (e.g. inventory number). Members don't see it.
3. Members can then browse the equipment at `https://your-site.com/shared_item/`, or on any page where you add the shortcode below.

## Showing the equipment on a page

Add this shortcode to any page or post (for example the existing Telescope Loan Program page):

```
[taas_loan_items]
```

It works like the old Vik Rent Items pages:

1. **Category cards:** a card with a picture and name for each category (Telescopes, Premium Eyepieces, Accessories).
2. **Click a category:** the same page lists its items. Each has a picture, name, short description, an **In / Out / Requested** label and a **View details** button.
3. **Click an item:** a clean item page with a big picture, the full description and its status. Members can **Request this item**. Visitors who aren't logged in can still see everything, plus a box with **Log in to request** and **Join TAAS** buttons.

Borrowers' names are never shown. The old `/shared_item/` address and category addresses forward to this page.

Category pictures and descriptions come from Vik Rent Items when you import. Categories without a picture use their first item's picture.

Options:

| Shortcode | What it shows |
| --- | --- |
| `[taas_loan_items]` | Category cards; click one to see its items |
| `[taas_loan_items view="list"]` | Every item as a list, grouped by category |
| `[taas_loan_items view="grid"]` | Every item as picture cards, grouped by category |
| `[taas_loan_items category="telescopes,accessories"]` | Only these categories (use the slugs), in this order |
| `[taas_loan_items status="no"]` | Hide the In / Out labels |

In the block editor, add a **Shortcode** block and paste it in.

### A page for each group

| Shortcode | For | What it shows |
| --- | --- | --- |
| `[taas_loan_members]` | Members | Their own loans, requests and wait list places, then the equipment to request. Visitors are asked to log in or join |
| `[taas_loan_non_members]` | Visitors | The equipment to browse, with **Log in** and **Join TAAS** buttons. Needs **Make public** to be on |
| `[taas_loan_manager]` | Telescope Loan Program Manager | Links to every Loan Program menu item and the settings |

The first two also take the options above. Links back from an item page go to the member page for members and the non-member page for visitors. A "member" is anyone who is logged in. The shortcodes are also listed at **Settings > TAAS Loan Program**.

### Giving the manager access

Site administrators can already use everything. For anyone else, an administrator goes to **Users**, edits the person and sets their **Role** to **Telescope Loan Program Manager**. They can then use every Loan Program screen and change its settings, but not the rest of the site's admin. Only administrators can use **Delete all data**.

### Moving over from Vik Rent Items

If the site already lists the equipment in **Vik Rent Items**, you can copy it all over instead of typing it in:

1. Install and activate this plugin on the **same WordPress site** that runs Vik Rent Items.
2. Go to **TAAS Loan Program > Import**.
3. Check the preview, then click **Import**. It works in small batches with a progress message, so keep the page open until it finishes.

For each item it copies the **name, description, categories, main picture and extra pictures**. The pictures go into the Media Library.

- Vik Rent Items itself isn't changed, so you can keep it running until you're ready to switch.
- It's safe to run again: items that were already imported are skipped, and any that are missing their picture get it.
- If it stops part way (for example the connection drops), click **Import** again to carry on.
- Each item's **Package Number** is its Vik Rent Items ID. Units of the same item share it.
- Items hidden in Vik Rent Items come in as **drafts**.
- An item with more than one unit (e.g. 2 identical Solar Binoculars) comes in as separate entries, "Solar Binoculars #1" and "#2", so each one can be lent out on its own. They share the same pictures.

On the command line (WP-CLI), the same import is:

```sh
wp taas-loan import-vri --dry-run   # preview only
wp taas-loan import-vri             # import
```

## Equipment database

**TAAS Loan Program > Equipment** lists every telescope, eyepiece and accessory TAAS owns. It's filled from the **Telescopes**, **Eyepieces** and **Accessories** tabs of the Loan Program Master spreadsheet:

1. Click **Import spreadsheet**, choose the `.xlsx` file and click **Preview**.
2. Check what will be added and updated, then click **Import**.

- Rows are matched on **ID** (e.g. `TLS1`), so you can import again whenever the spreadsheet changes. The spreadsheet's values replace the ones in the database.
- IDs with no description are skipped.
- Equipment that's no longer in the spreadsheet is kept unless you tick the box to delete it.
- The other tabs, which name borrowers, aren't read, and the file isn't kept on the website.
- Packages and loans aren't changed.
- Equipment is matched to packages by **Package Number**. A package's page lists its equipment by name under **In this package**; its edit screen also shows IDs, values and comments. If your theme has its own `single-shared_item.php`, add `TAAS_Loan_Equipment::render_item( $taas_package );` to it.
- Column headings must be in the first row. Columns can be in any order.

On the command line:

```sh
wp taas-loan import-equipment "Loan Program Master.xlsx" --dry-run   # preview only
wp taas-loan import-equipment "Loan Program Master.xlsx"             # import (add --remove-missing to delete the rest)
```

## Telescope numbers

**TAAS Loan Program > Telescope Numbers** counts the telescope packages by type and size (like the spreadsheet's **Numbers** tab) and by tracking, with how many are available and on loan right now. Units that share a Package Number count as one package. Drafts aren't counted.

It uses each package's **Type**, **Size** and **Tracking**, which are also shown on its website page. **Import spreadsheet** fills them in from the **Package** tab of the Loan Program Master spreadsheet, with a preview first:

- Rows are matched to packages by **Package Number**. Rows without a Type, Size or Tracking are skipped, and the other columns, which name borrowers, aren't used.
- The Type codes are D (Dobsonian), R (Refractor), S (SCT), B (Binoculars), M (Cat/Mak), N (Newtonian), SS (Smart Scope) and SP (Special).
- Sizes up to 25 are inches; bigger ones are millimeters. Refractors with "Solar" in their name are counted separately.
- You can also change them in the **Telescope** box on a package's edit screen. Importing again replaces them with the spreadsheet's values.

If your theme has its own `single-shared_item.php`, add `TAAS_Loan_Telescopes::render_item( $taas_post->ID );` to it.

On the command line: `wp taas-loan import-telescopes "Loan Program Master.xlsx"` (with `--dry-run` to preview).

## Inventory sheets

**TAAS Loan Program > Inventory Sheets** has a sheet for each telescope package: the telescope, its eyepieces and accessories, and everything else in the package. **Edit** changes a sheet; **Print** opens it with the TAAS logo, ready to print. **Print all** puts each package on its own page.

- An item with an ID is a telescope, eyepiece or accessory from the Equipment page. Picking an ID fills in its description, which you can still change. Items without an ID are any text.
- The edit page warns when a sheet and the equipment list disagree, e.g. an ID that belongs to another package.
- The text under the logo is the same on every sheet, and can be changed at the bottom of the page.

**Import spreadsheet** reads the `P-1`, `P-2`, ... tabs of the Loan Program Master spreadsheet, with a preview first. New sheets are ticked. Sheets that are different on the website are only replaced if you tick them, so edits made here aren't lost.

On the command line: `wp taas-loan import-inventory "Loan Program Master.xlsx"` (with `--dry-run`, or `--replace` to replace sheets that are different).

## Package history

**TAAS Loan Program > Package History** shows who had each package and when. Checkouts and returns on the website are added as they happen, including loans that were already on the website when this was installed (for those that had been returned, the due date is used, because the real day wasn't recorded).

**Import spreadsheet** adds past loans from the **Package Loans** tab of the Loan Program Master spreadsheet, with a preview first:

- Each package starts with a line like `Package 1 - Name`, followed by its loans: From, To and Name.
- **An empty To date means the package is still out.** It's checked out on the website too, linked to the member's account if exactly one has that name. Otherwise the loan has only the name. No emails are sent.
- Importing again updates past loans. Loans the website follows are never changed; the preview tells you if the spreadsheet disagrees.
- Dates that look wrong are listed under **Please check**.

On the command line: `wp taas-loan import-history "Loan Program Master.xlsx"` (with `--dry-run` or `--remove-missing`).

## Settings

Found under **Settings > TAAS Loan Program**:

| Setting | What it does | Suggested for TAAS |
| --- | --- | --- |
| Make public (visible without login) | Lets anyone see the equipment list, not just logged-in members | **On.** Anyone can browse; checking out still needs a member login. |
| Hide rating and comment form | Turns off member reviews | Your choice |
| Join page | Where the **Join TAAS** button goes | Leave empty: it finds the `/join-taas/` page |
| Login page | Where the **Log in to request** button goes | Leave empty: it finds the `/login/` page |
| Telescope Loan Program Manager name | Shown with the title in emails to members, like "Name (Telescope Loan Program Manager)" | The manager's name. Empty shows only the title |
| Telescope Loan Program Manager email | Who gets the email when a member requests an item. Separate several with commas | The Telescope Loan Program Manager's address. Empty uses the site admin email |
| Mobile / Home phone field | Which [Participants Database](https://xnau.com/work/wordpress-plugins/participants-database/) fields go in the request email | Leave on **Automatic** if it shows the right fields |
| Confirm requests to members | Emails the member that their request arrived and the Telescope Loan Program Manager will be in touch. Replying reaches the Telescope Loan Program Manager | **On** |
| Send emails from | The address request emails come from (shown as "TAAS Loan Program") | Leave empty for `noreply@` this site's domain |
| Send test email | Sends a sample request (with you as the member) to the Telescope Loan Program Manager email | Try it after saving |
| Private test link | A link that sends a test email without logging in. Anyone with it can send one (at most once a minute), so keep it private. **Make a new link** turns off the old one | Bookmark it |

### Starting over

At the bottom of **Settings > TAAS Loan Program**, **Delete all data** permanently removes every item, loan record, category, piece of equipment, package history entry and inventory sheet, plus (if ticked) the pictures attached to items. Type `DELETE` to confirm. The three starting categories are then added again. Your settings, other pages and posts, and Vik Rent Items are not touched. Back up the site first: this can't be undone.

On the command line: `wp taas-loan reset` (add `--keep-pictures` to keep the pictures).

## Handling loans

1. A logged-in member clicks the request button on an item. The Telescope Loan Program Manager gets an email with the item, the member's name, email, mobile and home phone, and an **Open the Loan Portal** button, and the item shows as **requested**. Phone numbers come from the member's Participants Database record with the same email as their WordPress account. Replying to the email goes straight to the member. The member also gets a confirmation email saying the Telescope Loan Program Manager will be in touch.
2. When the member picks it up, set the item's **Availability** to **Checked Out** on **All packages** and fill in the small box, or use **TAAS Loan Program > Check out** (or the **Check it out to them** button in the request email). The return date is set 30 days after pickup. The loan team (the Telescope Loan Program Manager email) and the member each get an email with the return date. Members who didn't request online can be checked out the same way.
3. When it comes back, set it to **Returned** (on All packages, or **Mark as returned** on Lendings). If something's wrong, use **Damaged needs repair** instead: the website shows **Being repaired** and nobody can borrow it until it's marked Returned. Add a note on the loan (e.g. "missing lens cap") from Lendings > Edit.

**Wait lists:** if every unit of a package is on loan or requested, its item page offers members a place on the wait list. Units with the same Package Number share one list. The bottom of the Lendings page shows each package's list in order, with contact details, and a **Check out** link when a unit is free. When a unit comes back, it's held for the first member in line, who gets an email. The website shows **On hold**, and only they can request it. If they leave the list or you **Remove** them, the next member gets the email. Requesting it or having it checked out takes a member off the list.

The full step-by-step guide is in the admin at **TAAS Loan Program > Manual**.

> **Note:** the Lendings list shows dates day first (`dd/mm/yyyy`).

## Planned features

Requested by the Telescope Loan Program Manager. More details are coming.

- [x] **In/Out status:** show a clear "In" or "Out" on every item, in the list and on the item page.
- [ ] **30-day reminders:** email the LPM when a loan reaches 30 days, so they can decide whether to ask for it back. (Not an "overdue" notice: there are no late returns.)
- [ ] **No fixed return date:** let the LPM leave the return date empty, so an item stays **Out** until it's actually returned.
- [ ] **Show the loan rules on the site:** so members see them before they request an item.
- [x] **LPM email setting:** send request emails to the LPM, not the site's admin email. (Reminder emails will use it too.)
- [x] **Waiting list:** let members request an item that's out, and show the LPM who's waiting, in order.
- [x] **Join link:** point "register" links to the [TAAS membership page](https://taas.org/join-taas/) instead of WordPress sign-up.
- [x] **Privacy:** don't show the borrower's username to the public.

## Customizing the look

The pages members see come from these template files:

| File | What it shows |
| --- | --- |
| `templates/archive-shared_item.php` | The full equipment list |
| `templates/Walker_Category_Posts.php` | How each item appears in the list |
| `templates/single-shared_item.php` | A single item page with the request form |

## For developers

### How loans are stored

Equipment items are a WordPress custom post type (`shared_item`) with their own categories. Loans are stored as WordPress comments, mapped like this:

| Loan field | `wp_comments` column |
| --- | --- |
| Member | `user_id` |
| Item | `comment_post_ID` |
| Pickup date | `comment_date` |
| Return date | `comment_date_gmt` |
| Status (`out`, `returned`, `damaged`) | comment meta `taas_loan_status` |
| Review | `comment_content` |
| Volunteer notes | `comment_agent` |
| Rating | `comment_karma` |

Wait list entries are also rows in `wp_comments`, with the type and status `taas_waitlist`. The lowest `comment_ID` is first in line.

Equipment is in its own table, `wp_taas_equipment`, with one row per piece of gear. Package history is in `wp_taas_package_history`; rows with a `lending_id` follow that loan. A telescope's type, size and tracking are post meta (`_taas_telescope_type`, `_taas_telescope_size`, `_taas_telescope_tracking`). Inventory sheets are in `wp_taas_inventory`, one row per Package Number with its items as JSON.

To add more fields to items or loans, use [Advanced Custom Fields](https://wordpress.org/plugins/advanced-custom-fields/).

Internal names (`sharing-club`, `shared_item`) are kept from the original plugin so existing data and translations keep working.

### Running the checks

Every push to `master` and every pull request is checked automatically on GitHub. To run the same checks on your computer:

```sh
npm install        # JavaScript and CSS tools
npm run lint       # check JavaScript and CSS

composer update    # PHP tools (needs PHP and Composer)
composer lint      # check PHP for security, compatibility and translation issues

bin/check-translations.sh   # check translation files (needs gettext)
```

The PHP check is in report-only mode for now while issues from the original plugin are fixed. See `PHPCS_BLOCKING` in `.github/workflows/ci.yml`.

### Translations

Translation files are in the `languages` folder (`.po` / `.mo`). Text domain: `sharing-club`. French and Dutch are included from the original plugin.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Credits

- Built for [The Albuquerque Astronomical Society](https://taas.org/).
- Based on **Sharing Club** by Manu Z. (netdelight), with contributions from jdevroed, mpol and joeytroy.
- Plugin icon based on "Hand" by Nick Abrams from the Noun Project.

## License

Licensed under the GNU General Public License v2.0 or later. See [LICENSE](LICENSE).
