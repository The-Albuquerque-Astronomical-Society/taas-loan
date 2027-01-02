# Changelog

All notable changes to this project are listed here.

## [Unreleased]

## [2.15.1] - 2027-01-02

- **Lendings** is now called **Package Status**, and has four sections: **Checked Out**, **Requested**, **Wait Lists** and **Damaged**. Its address is the same.
- Requested packages can be checked out, edited or cancelled there, and damaged ones can be edited or marked as returned. The links on **All packages** are still there too.
- The **Open the Loan Portal** button in request emails opens the **Requested** section.

## [2.15.0] - 2027-01-02

- **Lendings** only lists packages that are checked out. Requests and packages being repaired are on **All packages**, which has new **Edit request**, **Cancel request** and **Edit repair notes** links. The **Open the Loan Portal** button in request emails goes there too.
- **Lendings** has a **Package Number** column and starts sorted by it. Users are shown as "Lastname, Firstname". The id after each package's name and the **Availability** column are gone, and the columns are in a new order.

## [2.14.0] - 2027-01-02

- New **Asset Inventory** page, also linked from the manager page. It adds up the value of the telescopes, eyepieces and accessories, with a total for each category, and downloads as an Excel file that also lists every item.

## [2.13.2] - 2027-01-01

- New **Have a question?** form at the bottom of the member equipment page. It emails the member's question to the Telescope Loan Program Manager, with the member's email and phone numbers. Replying goes to the member.

## [2.13.1] - 2027-01-01

- The explanation on the member and non-member equipment pages is larger and centered over the category pictures.
- The category pictures are all the same size, three across when there's room. Small photos used to be shown smaller than the others.

## [2.13.0] - 2027-01-01

- Visitors who aren't logged in no longer see whether packages are in or out, on the equipment pages or the item pages. Neither does anyone on the `[taas_loan_non_members]` page.
- The visitors' button on item pages says **Click here to join TAAS and borrow this item.** It still opens the box with **Log in** and **Join TAAS**.
- When a member joins a wait list, they and the Telescope Loan Program Manager each get an email saying so, with their place in line.
- New **Return Request** button on **Lendings** for packages that are checked out. It emails the borrower, asking them to return the package when convenient and to contact the Telescope Loan Program Manager to arrange a date, time and location. The list shows when it was last sent.
- The member and non-member equipment pages explain how the loan program works, above the three category pictures.
- Fixed email subjects showing codes instead of quote marks, such as `8&#8243;` for 8".
- Members see when a package that's on loan can be recalled: on its return date, or now if that date has passed.

## [2.12.0] - 2027-01-01

- **Program Statistics** on the manager page also shows the number of packages in each category.
- **Telescope Numbers** only shows the number of packages. The Share, Available, On loan and Requested columns are gone; **Program Statistics** shows what's available and on loan.
- Fixed inventory sheets printing as a blank page on a Mac. The page now says to press **⌘P** instead of showing a **Print** button, which caused it. Other computers keep the button.

## [2.11.0] - 2027-01-01

- **Right now** on the manager page is now **Program Statistics**, with a column for each category: how many packages are available, requested, on loan and being repaired, and the percentage on loan. Packages being repaired aren't counted in the percentage.
- Each printed **Inventory Sheet** always fits on one page, 4 by 6 inches. Long sheets get smaller text instead of continuing on another sheet.
- Items without an ID are printed below the others, side by side in two columns.

## [2.10.0] - 2027-01-01

- All dates are shown as **MM/DD/YY**, on the screens, the website and in emails.
- Printed **Inventory Sheets** are at most 4 inches wide and 6 inches high. Long sheets get smaller text, and very long ones continue on another sheet.
- **Right now** on the manager page is larger and centered, and also shows how many telescopes are available for loan and the percentage of telescope packages on loan. Telescopes being repaired aren't counted in the percentage.

## [2.9.0] - 2027-01-01

- Telescope packages have a **Size** and **Weight**, for the whole package, set in the **Telescope** box on the edit screen and shown on their website page.
- What used to be a telescope's **Size** is now called **Aperture**. Apertures already entered are kept.

## [2.8.0] - 2027-01-01

- The link back to the list on the equipment pages is a box with a left arrow.
- **Re-Order** starts sorted by **Package Number**, smallest first, until a custom order is saved.
- **In this package** on a telescope package's page lists everything on its inventory sheet, in the same order, with focal lengths or magnifications. Packages without a sheet still list their equipment.

## [2.7.0] - 2026-12-29

- **Lendings** shows when each borrower's TAAS membership expires, in red if it has expired. Dates come from Participants Database or Restrict Content Pro; choose which in the settings.
- Memberships are checked every morning. If someone who has a package has expired, the Telescope Loan Program Manager gets an email, once for each expired membership.
- Anyone can see the equipment on a page with `[taas_loan_non_members]`, and the item pages, even if **Make TAAS Loan Program public** is off. Visitors are asked to log in or join TAAS when they click **Request this item** or **Join the wait list**.
- **Contact** button on every loan: shows the borrower's email, phone numbers, address and membership, with a **Print** button.

## [2.6.0] - 2026-12-29

- New **Archive** page: **Export** downloads everything in the loan program as one file (packages, categories, loans, wait lists, package history, equipment, inventory sheets, settings and, if wanted, pictures). **Import** replaces everything with an archive, and is only for administrators. If an import fails, the data stays as it was. Also `wp taas-loan export` and `wp taas-loan import`.
- The **Equipment** lists can be edited: click an ID to change or delete it, or **Add equipment** to add a telescope, eyepiece or accessory.
- **Package History** lines can be edited and deleted. The loans on the Lendings page aren't changed.
- Removed importing from the Loan Program Master spreadsheet, on the Equipment, Package History, Telescope Numbers and Inventory Sheets pages, and the commands `import-equipment`, `import-history`, `import-telescopes` and `import-inventory`. What was imported before is kept.
- Removed the Vik Rent Items **Import** page, its command `import-vri`, and the Vik Rent Items ID. Packages that used the ID as their Package Number keep the same number.

## [2.5.0] - 2026-12-29

- Three new shortcodes, one page for each group: **`[taas_loan_members]`** (a member's own loans and the equipment to request), **`[taas_loan_non_members]`** (the equipment to browse, with Log in and Join TAAS buttons) and **`[taas_loan_manager]`** (links to every Loan Program menu item and the settings).
- New **Telescope Loan Program Manager** role, for running the loan program without being a site administrator. It can use every Loan Program screen and change its settings, but only administrators can use **Delete all data**.
- The settings page lists the shortcodes and the page each one is on.

## [2.4.0] - 2026-12-28

- Telescope packages have a **Type**, **Size** and **Tracking**, shown on their website page and editable in the new **Telescope** box on the edit screen.
- New **Telescope Numbers** page: how many telescope packages there are by type and size, and by tracking, and how many are available or on loan. **Import spreadsheet** fills in the details from the Package tab of the Loan Program Master spreadsheet, with a preview first. Also `wp taas-loan import-telescopes`.
- New **Inventory Sheets** page: a sheet for each telescope package listing everything that belongs in it, to edit and print, one at a time or all together. **Import spreadsheet** fills them from the P-1, P-2, ... tabs of the Loan Program Master spreadsheet and points out IDs that don't match the equipment list. Also `wp taas-loan import-inventory`.
- **Delete all data** also deletes inventory sheets.

## [2.3.0] - 2026-12-27

- New **Equipment** page and database: every telescope, eyepiece and accessory, with its ID, package or location, value and telescope specs. **Import spreadsheet** fills it from the Telescopes, Eyepieces and Accessories tabs of the Loan Program Master spreadsheet, with a preview first, and can be run again to bring in changes. Also `wp taas-loan import-equipment`.
- Each package's page lists the equipment **In this package**, matched by Package Number. Its edit screen also shows IDs, values and comments, and the Equipment page links to each package.
- New **Package History** page: who had each package and when, kept up to date as packages are checked out and returned. **Import spreadsheet** adds past loans from the Package Loans tab of the Loan Program Master spreadsheet, and checks out the ones with no To date. Also `wp taas-loan import-history`.
- **Delete all data** also deletes equipment and package history.

## [2.2.0] - 2026-12-27

- Three categories are added automatically: **Telescopes**, **Premium Eyepieces** and **Accessories**. Ones that already exist are kept as they are, and ones you rename or delete later don't come back.
- **Wait lists:** when every unit of a package is on loan or requested, members can join its wait list from the item page, see their place in line, and leave it. **Lendings** has a **Wait List** column and a **Wait Lists** section with everyone waiting for each package, in order. Checking a package out to a member takes them off its list.
- **Wait list holds:** when a package comes back, it's held for the first member in line, who gets an email. The website shows it as **On hold**, and other members can only join the wait list.
- "Object" is now "Package" in the menus, lists and manual.
- Every column on **All packages** can be sorted by clicking its heading, including Package Number, Availability, Categories and Excerpt. Packages with nothing in the column go last.
- **All packages** starts sorted by **Package Number**, smallest first.
- "Loan Director" and "Loan Manager" are now "Telescope Loan Program Manager" everywhere.
- New **Telescope Loan Program Manager name** setting. Emails to members show the name with the title.
- Removed the **Author** column from **All packages**.

## [2.1.0] - 2026-12-25

- Every object has a **Package Number**, shown on **All objects** and on its item page. Objects imported from Vik Rent Items use their Vik Rent Items ID, including those already imported. It can be changed, or added to other objects, on the edit screen.

## [2.0.0] - 2026-11-18

First release as the TAAS Loan Program, forked from Sharing Club 1.3.1 by netdelight.

### Running loans
- New **Check out** page: pick an item and a member, set the pickup and return dates, and the loan team and the member each get an email with the return date. Requested items are listed first and pick their requester automatically.
- **All objects** has an **Availability** dropdown on each unit. Picking **Checked Out** opens a small box right there to pick the member and dates (calendar pickers, return set 30 days out), adds the loan to Lendings, and sends the same emails as the Check out page.
- Every loan has a **Status**: Checked Out, Returned, or Damaged needs repair. It drives the **Availability** column on Lendings and All objects and the label members see on the website. A Checked Out item stays out until it's marked Returned.
- **Damaged needs repair** shows **Being repaired** on the website, and the item can't be requested or checked out until it's marked Returned.
- The lending form (Lendings > Edit) has a **Pickup date**, a **Return date** that fills in 30 days later, and the Status. Reviews and Rating are gone from it.
- New bulk action on Lendings: **Mark as damaged needs repair**.
- New **Manual** page: a plain-language guide to running the program, from requests to returns, every menu item, emails, settings and troubleshooting.

### Emails
- Requests email the Loan Manager: who asked, for which item, their email, mobile and home phone (from Participants Database), with **Open the Loan Portal** and **Check it out to them** buttons. Replying goes to the member.
- Members get a confirmation email when they request an item (can be turned off).
- Emails come from "TAAS Loan Program" at an address on the site's domain (**Send emails from** setting), and include a plain-text copy so spam filters accept them.
- **Send test email**, a **Private test link** that works without logging in, and a four-step **email check** to find out what's stopping emails from arriving.

### Website
- `[taas_loan_items]` shortcode: category cards that open a list of items (picture, short description, In / Out / Requested / Being repaired label). Options for a single list, picture grid, chosen categories, or no labels.
- Item pages show a clean card with a big picture and the full description, and are visible to everyone. Visitors get **Log in to request** and **Join TAAS** buttons (new **Join page** and **Login page** settings). Pages say "Loan Director".

### Admin
- Telescope menu icon and a clearer menu order: All objects, Lendings, Check out, Add object, Categories, other plugins' items, Import, Manual.
- **Import** copies equipment from Vik Rent Items: names, descriptions, short descriptions, categories (in the same order) and pictures, with one entry per unit ("Name #1", "Name #2"). Runs in small batches so big imports don't time out, and is safe to run again. Also `wp taas-loan import-vri`.
- **Delete all data** at the bottom of Settings > TAAS Loan Program (and `wp taas-loan reset`) to start over.

### Fixes and security
- Members can only review their own loans (before, the review form could change any comment on the site).
- An item that's already out can't be requested again.
- Fixed a database error on the Lendings page ("Column 'comment_ID' in field list is ambiguous").
- Automatic updates from WordPress.org are turned off, so the original plugin can't overwrite this fork.

## [1.3.1] - 2022-12-02

- Fixed some missing translations (thanks joeytroy).

## [1.3] - 2019-03-13

- Fixed the user name display bug on the shared item page.
- Added an option to make shared items visible to anyone (no login needed).
- Added an option to hide the rating and comment form.

## [1.2]

- Fixed the admin capabilities bug.
- Added Dutch translation (thanks Jeroen).

## [1.1]

- Items: the "excerpt" field can hold a short admin-only note (e.g. library reference).
- Lendings: added an "admin note" field (e.g. returned damaged, broken, dirty). Thanks Jeroen for the suggestions.
- Better compatibility with other plugins such as ACF, Ultimate Member and Really Simple CSV Importer.

## [1.0]

- First public release.
