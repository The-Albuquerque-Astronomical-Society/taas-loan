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
- See what's checked out: who has it, when it went out and when it's due back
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
   - **Package Number:** the item's number, shown on **All packages** and its item page. Give units of the same item the same number
   - **Excerpt:** a private note for volunteers (e.g. inventory number). Members don't see it.
3. Members can then browse the equipment at `https://your-site.com/shared_item/`, or on any page where you add the shortcode below.

## Showing the equipment on a page

Add this shortcode to any page or post (for example the existing Telescope Loan Program page):

```
[taas_loan_items]
```

1. **Category cards:** a card with a picture and name for each category (Telescopes, Premium Eyepieces, Accessories).
2. **Click a category:** the same page lists its items. Each has a picture, name, short description, a **View details** button and, for members, an **In / Out / Requested** label.
3. **Click an item:** a clean item page with a big picture, the full description and, for members, its status. Members can **Request this item**. Visitors who aren't logged in don't see whether it's in or out. Their button says **Click here to join TAAS and borrow this item.** and opens a box with **Log in** and **Join TAAS** buttons.

If a package is on loan, members also see when it can be recalled: "This package can be recalled on" its return date, or, once that date has passed, "The package can be recalled and may be available in a few days."

Borrowers' names are never shown. The old `/shared_item/` address and category addresses forward to this page.

Categories without a picture of their own use the sharpest picture of their items.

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
| `[taas_loan_members]` | Members | Their own loans, requests and wait list places, then the equipment to request and, at the bottom, a **Have a question?** form that emails the Telescope Loan Program Manager. Visitors are asked to log in or join |
| `[taas_loan_non_members]` | Visitors | The equipment, for anyone to browse without logging in. Doesn't show what's in or out. Someone who tries to borrow an item is asked to log in or join TAAS |
| `[taas_loan_manager]` | Telescope Loan Program Manager | **Program Statistics**: how many packages are in each category, how many are available, requested, on loan and being repaired, and the percentage on loan (not counting those being repaired); then links to every Loan Program menu item and the settings |

The first two start with an explanation of how the program works, above the category pictures, and also take the options above. Links back from an item page go to the member page for members and the non-member page for visitors. A "member" is anyone who is logged in. The shortcodes are also listed at **Settings > TAAS Loan Program**.

### Giving the manager access

Site administrators can already use everything. For anyone else, an administrator goes to **Users**, edits the person and sets their **Role** to **Telescope Loan Program Manager**. They can then use every Loan Program screen and change its settings, but not the rest of the site's admin. Only administrators can use **Delete all data**.

## Equipment database

**TAAS Loan Program > Equipment** lists every telescope, eyepiece and accessory TAAS owns. Click an ID to change or delete it, or **Add equipment** to add one. An ID (e.g. `TLS1`) can't be changed once it's added.

Equipment is matched to packages by **Package Number**. A package's edit screen shows its equipment with IDs, values and comments. Its website page lists everything on its [inventory sheet](#inventory-sheets) under **In this package**, without IDs, or its equipment if it has no sheet. If your theme has its own `single-shared_item.php`, add `TAAS_Loan_Equipment::render_item( $taas_package );` to it.

## Asset inventory

**TAAS Loan Program > Asset Inventory**, also linked from the `[taas_loan_manager]` page, adds up the values on the Equipment page: a total each for telescopes, eyepieces and accessories, and one for everything. **Download Excel file** saves it as an `.xlsx` file, with a sheet of totals and a sheet listing the items in each category. Items without a value aren't in the totals; the page shows how many there are.

## Telescope numbers

**TAAS Loan Program > Telescope Numbers** counts the telescope packages by type and aperture and by tracking. Units that share a Package Number count as one package. Drafts aren't counted.

It uses each package's **Type**, **Aperture** and **Tracking**, which are also shown on its website page. Set them in the **Telescope** box on the package's edit screen. Apertures up to 25 are inches; bigger ones are millimeters. Refractors with "Solar" in their name are counted separately.

The box also has **Size** and **Weight**, for how big and heavy the whole package is to carry. They're shown on the website page as typed, and aren't counted.

If your theme has its own `single-shared_item.php`, add `TAAS_Loan_Telescopes::render_item( $taas_post->ID );` to it.

## Inventory sheets

**TAAS Loan Program > Inventory Sheets** has a sheet for each telescope package: the telescope, its eyepieces and accessories, and everything else in the package. **Edit** changes a sheet; **Print** opens it with the TAAS logo, ready to print. **Print all** puts each package on its own page.

- An item with an ID is a telescope, eyepiece or accessory from the Equipment page. Picking an ID fills in its description, which you can still change. Items without an ID are any text.
- The edit page warns when a sheet and the equipment list disagree, e.g. an ID that belongs to another package.
- On a Mac, the page says to press ⌘P instead of showing a Print button, because the print window could go blank when opened by the button.
- A printed sheet is at most 4 inches wide and 6 inches high, on any paper. Each package is on one page: long sheets get smaller text. Items without an ID are printed below the others, in two columns.
- The text under the logo is the same on every sheet, and can be changed at the bottom of the page.

## Package history

**TAAS Loan Program > Package History** shows who had each package and when. Checkouts and returns on the website are added as they happen, including loans that were already on the website when this was installed (for those that had been returned, the due date is used, because the real day wasn't recorded).

**Edit** changes a line's package, borrower or dates, and **Delete** removes it. Neither changes the loan on the Package Status page. Later changes to that loan don't undo it: an edited line only still gets its return date from the loan, and a deleted line doesn't come back.

## Archive

**TAAS Loan Program > Archive** saves everything in the loan program to one `.zip` file, and can put it back.

**Export** includes packages, categories, loans, requests, wait lists, package history, equipment, inventory sheets and settings. Pictures are included if you leave the box ticked, which makes a much bigger file. **The file has members' names and email addresses and who borrowed what, so keep it private.**

**Import** replaces everything in the loan program, including settings, with what's in the archive. Only administrators can do it, and it can't be undone, so export first.

- The whole archive is checked first. If the import fails, the data stays as it was.
- No emails are sent.
- Loans are linked to the member's account on this website, matched by account or email address. If there is none, the loan keeps the member's name; someone on a wait list is left off. Accounts themselves aren't in the archive.
- Pictures already in the Media Library are used again. Others are added from the archive. None are deleted.
- The private test link isn't in the archive.
- A file bigger than the server's upload limit won't arrive. Raise the limit, or use the command line.

```sh
wp taas-loan export                       # or: wp taas-loan export backup.zip --without-pictures
wp taas-loan import backup.zip            # asks first; add --yes to skip that
```

`archive.json` in the zip is plain text, so the data can be read without the plugin.

## Settings

Found under **Settings > TAAS Loan Program**:

| Setting | What it does | Suggested for TAAS |
| --- | --- | --- |
| Make public (visible without login) | Lets anyone see the equipment on a `[taas_loan_items]` page. A page with `[taas_loan_non_members]` is always public, and so are the item pages once there is one | **On.** Anyone can browse; checking out still needs a member login. |
| Hide rating and comment form | Turns off member reviews | Your choice |
| Join page | Where the **Join TAAS** button goes | Leave empty: it finds the `/join-taas/` page |
| Login page | Where the **Log in to request** button goes | Leave empty: it finds the `/login/` page |
| Telescope Loan Program Manager name | Shown with the title in emails to members, like "Name (Telescope Loan Program Manager)" | The manager's name. Empty shows only the title |
| Telescope Loan Program Manager email | Who gets the email when a member requests an item. Separate several with commas | The Telescope Loan Program Manager's address. Empty uses the site admin email |
| Mobile / Home phone field | Which [Participants Database](https://xnau.com/work/wordpress-plugins/participants-database/) fields go in the request email | Leave on **Automatic** if it shows the right fields |
| Membership expiration date | Where to find when a member's TAAS membership expires: a Participants Database field, or Restrict Content Pro | Check that **Automatic** shows the right one |
| Confirm requests to members | Emails the member that their request arrived and the Telescope Loan Program Manager will be in touch. Replying reaches the Telescope Loan Program Manager | **On** |
| Send emails from | The address request emails come from (shown as "TAAS Loan Program") | Leave empty for `noreply@` this site's domain |
| Send test email | Sends a sample request (with you as the member) to the Telescope Loan Program Manager email | Try it after saving |
| Private test link | A link that sends a test email without logging in. Anyone with it can send one (at most once a minute), so keep it private. **Make a new link** turns off the old one | Bookmark it |

### Starting over

At the bottom of **Settings > TAAS Loan Program**, **Delete all data** permanently removes every item, loan record, category, piece of equipment, package history entry and inventory sheet, plus (if ticked) the pictures attached to items. Type `DELETE` to confirm. The three starting categories are then added again. Your settings and other pages and posts are not touched. Export an **Archive** first: this can't be undone.

On the command line: `wp taas-loan reset` (add `--keep-pictures` to keep the pictures).

## Handling loans

1. A logged-in member clicks the request button on an item. The Telescope Loan Program Manager gets an email with the item, the member's name, email, mobile and home phone, and an **Open the Loan Portal** button, and the item shows as **requested**. Phone numbers come from the member's Participants Database record with the same email as their WordPress account. Replying to the email goes straight to the member. The member also gets a confirmation email saying the Telescope Loan Program Manager will be in touch.
2. When the member picks it up, set the item's **Availability** to **Checked Out** on **All packages** and fill in the small box, or use **TAAS Loan Program > Check out** (or the **Check it out to them** button in the request email). The return date is set 30 days after pickup. The loan team (the Telescope Loan Program Manager email) and the member each get an email with the return date. Members who didn't request online can be checked out the same way.
3. When it comes back, set it to **Returned** (on All packages, or **Mark as returned** on Package Status). If something's wrong, use **Damaged needs repair** instead: the website shows **Being repaired** and nobody can borrow it until it's marked Returned. Add a note (e.g. "missing lens cap") with **Edit repair notes** in the Damaged section of Package Status.

**Package Status** has four sections: the packages that are **Checked Out**, those **Requested**, the **Wait Lists**, and those that are **Damaged**. Packages are sorted by Package Number. **Edit request**, **Cancel request** and **Edit repair notes** are also on **All packages**, under Availability.

**Wait lists:** if every unit of a package is on loan or requested, its item page offers members a place on the wait list. When someone joins, they and the Telescope Loan Program Manager each get an email with their place in line. Units with the same Package Number share one list. The **Wait Lists** section of the Package Status page shows each package's list in order, with contact details, and a **Check out** link when a unit is free. When a unit comes back, it's held for the first member in line, who gets an email. The website shows **On hold**, and only they can request it. If they leave the list or you **Remove** them, the next member gets the email. Requesting it or having it checked out takes a member off the list.

The full step-by-step guide is in the admin at **TAAS Loan Program > Manual**.

### Memberships

Borrowers have to stay TAAS members while they have equipment.

- **Package Status** shows each borrower's **Membership expires** date. An expired one is red. The date is looked up each time the page opens, so a renewal shows as soon as it's recorded.
- Every morning around 6, the memberships of everyone who has a package are checked. If any has expired, the Telescope Loan Program Manager email gets one message listing them. Each expiration is emailed once; the date stays red on Package Status until they renew. A membership is good through its expiration date.
- **Not on file** means no date was found. Members are matched by their WordPress account, or its email address in Participants Database.
- WordPress runs daily jobs when someone visits the site, so on a quiet day the check can be late.

**Return Request** on a package that's checked out emails the borrower, after asking you to confirm. It asks them to return the package when convenient, and to contact the Telescope Loan Program Manager to arrange a date, time and location. Replying reaches the manager. The list shows when it was last sent.

**Contact** on a loan shows the borrower's email, phone numbers, address and membership, with a **Print** button. The address comes from the Participants Database fields `address`, `city`, `state` and `zip`.

> **Note:** dates are shown as `MM/DD/YY` everywhere, whatever the site's date format is. Boxes for typing a date follow the computer's own settings.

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

Equipment is in its own table, `wp_taas_equipment`, with one row per piece of gear. Package history is in `wp_taas_package_history`; rows with a `lending_id` follow that loan, unless its comment meta `taas_loan_history` says the row was `edited` or `deleted` by hand. A telescope's type, aperture, tracking, size and weight are post meta (`_taas_telescope_type`, `_taas_telescope_size`, `_taas_telescope_tracking`, `_taas_telescope_dimensions`, `_taas_telescope_weight`). Inventory sheets are in `wp_taas_inventory`, one row per Package Number with its items as JSON.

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
