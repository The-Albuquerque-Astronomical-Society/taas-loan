<?php
/**
 * "Manual" page: how to run the TAAS Loan Program, in plain language.
 *
 * @package TAAS_Loan_Program
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * TAAS Loan Program > Manual.
 */
class TAAS_Loan_Manual {

	/** Admin page slug. */
	const PAGE = 'taas_loan_manual';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
	}

	/**
	 * Add TAAS Loan Program > Manual.
	 */
	public static function add_menu() {
		add_submenu_page(
			'edit.php?post_type=shared_item',
			__( 'TAAS Loan Program Manual', 'sharing-club' ),
			__( 'Manual', 'sharing-club' ),
			TAAS_Loan_Access::CAP,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Link to an admin screen.
	 *
	 * @param string $path  Path under wp-admin.
	 * @param string $label Link text.
	 * @return string HTML.
	 */
	private static function link( $path, $label ) {
		return '<a href="' . esc_url( admin_url( $path ) ) . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * The manual.
	 */
	public static function render() {
		if ( ! current_user_can( TAAS_Loan_Access::CAP ) ) {
			return;
		}
		$objects   = self::link( 'edit.php?post_type=shared_item', 'All packages' );
		$add       = self::link( 'post-new.php?post_type=shared_item', 'Add package' );
		$cats      = self::link( 'edit-tags.php?taxonomy=shared_item_category&post_type=shared_item', 'Categories' );
		$lendings  = self::link( 'edit.php?post_type=shared_item&page=display_lending_table', 'Package Status' );
		$checkout  = self::link( 'edit.php?post_type=shared_item&page=' . TAAS_Loan_Checkout::PAGE, 'Check out' );
		$equipment = self::link( 'edit.php?post_type=shared_item&page=' . TAAS_Loan_Equipment::PAGE, 'Equipment' );
		$inventory = self::link( 'edit.php?post_type=shared_item&page=' . TAAS_Loan_Inventory::PAGE, 'Inventory Sheets' );
		$assets    = self::link( 'edit.php?post_type=shared_item&page=' . TAAS_Loan_Assets::PAGE, 'Asset Inventory' );
		$numbers   = self::link( 'edit.php?post_type=shared_item&page=' . TAAS_Loan_Telescopes::PAGE, 'Telescope Numbers' );
		$history   = self::link( 'edit.php?post_type=shared_item&page=' . TAAS_Loan_History::PAGE, 'Package History' );
		$archive   = self::link( 'edit.php?post_type=shared_item&page=' . TAAS_Loan_Archive::PAGE, 'Archive' );
		$settings  = self::link( 'options-general.php?page=theme-settings', 'Settings > TAAS Loan Program' );
		$days      = (int) TAAS_Loan_Checkout::DEFAULT_DAYS;
		$allowed   = array(
			'a' => array( 'href' => array() ),
		);
		$a         = function ( $html ) use ( $allowed ) {
			echo wp_kses( $html, $allowed );
		};
		?>
		<style>
			.taas-manual { max-width: 860px; }
			.taas-manual h2 { margin-top: 2em; padding-top: 1em; border-top: 1px solid #dcdcde; }
			.taas-manual h3 { margin-top: 1.5em; }
			.taas-manual p, .taas-manual li { font-size: 14px; line-height: 1.6; }
			.taas-manual ol, .taas-manual ul { margin-left: 1.5em; }
			.taas-manual ul { list-style: disc; }
			.taas-manual .taas-toc { background: #fff; border: 1px solid #dcdcde; padding: 12px 20px; columns: 2; }
			.taas-manual .taas-toc li { break-inside: avoid; }
			.taas-manual .taas-tip { background: #f0f6fc; border-left: 4px solid #72aee6; padding: 10px 14px; }
			.taas-manual .taas-warn { background: #fcf9e8; border-left: 4px solid #dba617; padding: 10px 14px; }
			.taas-manual table.widefat { max-width: 860px; }
			.taas-manual code { font-size: 13px; }
			@media (max-width: 782px) { .taas-manual .taas-toc { columns: 1; } }
		</style>
		<div class="wrap taas-manual">
			<h1>TAAS Loan Program Manual</h1>
			<p>Everything you need to run the TAAS equipment loan program: how a loan works from start to finish, what each menu does, and what to do when something goes wrong.</p>

			<ul class="taas-toc">
				<li><a href="#how">How a loan works</a></li>
				<li><a href="#status">What each status means</a></li>
				<li><a href="#request">When a request comes in</a></li>
				<li><a href="#checkout">Checking an item out</a></li>
				<li><a href="#return">When an item comes back</a></li>
				<li><a href="#waitlist">Wait lists</a></li>
				<li><a href="#damaged">Damaged items</a></li>
				<li><a href="#extend">Changing dates and late items</a></li>
				<li><a href="#members">Memberships and contact information</a></li>
				<li><a href="#menu">The menu, item by item</a></li>
				<li><a href="#items">Adding and editing items</a></li>
				<li><a href="#website">What members see on the website</a></li>
				<li><a href="#emails">Emails</a></li>
				<li><a href="#settings">Settings</a></li>
				<li><a href="#archive">Archive</a></li>
				<li><a href="#trouble">Troubleshooting</a></li>
			</ul>

			<h2 id="how">How a loan works</h2>
			<ol>
				<li><strong>A member asks.</strong> A logged-in member opens an item on the website and clicks <em>Request this item</em>.</li>
				<li><strong>You get an email.</strong> The Telescope Loan Program Manager gets an email with the member's name, email and phone numbers. The member gets an email saying their request arrived.</li>
				<li><strong>You arrange pickup.</strong> Reply to the email or call the member to set a time.</li>
				<li><strong>You check it out.</strong> When the member picks it up, set it to <em>Checked Out</em> (see <a href="#checkout">Checking an item out</a>). The return date is set <?php echo esc_html( $days ); ?> days after pickup, and the member and the loan team each get an email with the return date.</li>
				<li><strong>The member brings it back.</strong> Set it to <em>Returned</em>, or <em>Damaged needs repair</em> if something is wrong. A returned item is available to borrow again right away.</li>
			</ol>

			<h2 id="status">What each status means</h2>
			<table class="widefat striped">
				<thead>
					<tr><th>Status (in the admin)</th><th>Website shows</th><th>Can members request it?</th><th>Meaning</th></tr>
				</thead>
				<tbody>
					<tr><td><strong>Available</strong> / <strong>Returned</strong></td><td>In</td><td>Yes</td><td>On the shelf and ready to lend.</td></tr>
					<tr><td><strong>Requested</strong></td><td>Requested</td><td>No</td><td>A member has asked for it. Check it out to them when they pick it up.</td></tr>
					<tr><td><strong>Checked Out</strong></td><td>Out</td><td>No</td><td>A member has it. It stays Checked Out until you mark it Returned, even after the return date.</td></tr>
					<tr><td><strong>Damaged needs repair</strong></td><td>Being repaired</td><td>No</td><td>Broken or missing parts. It can't be requested or checked out until you mark it Returned.</td></tr>
				</tbody>
			</table>
			<p>The status you pick is what the <strong>Availability</strong> column shows on <?php $a( $objects ); ?>, and what members see on the website. <?php $a( $lendings ); ?> has a section each for packages that are checked out, requested and damaged, and for the wait lists.</p>

			<h2 id="request">When a request comes in</h2>
			<ol>
				<li>Open the request email. It has the member's contact details and a <em>Check it out to them</em> button.</li>
				<li>Contact the member to arrange pickup. Replying to the email goes straight to them.</li>
				<li>It's listed under <strong>Requested</strong> on <?php $a( $lendings ); ?>, and the item shows <em>Requested</em> on <?php $a( $objects ); ?>.</li>
				<li>When they pick it up, check it out (next section). Their request becomes the loan, so it isn't listed twice.</li>
			</ol>
			<p class="taas-tip">If a request isn't going ahead, click <strong>Cancel request</strong> next to it on <?php $a( $lendings ); ?>, or under its Availability on <?php $a( $objects ); ?>, so the item is available again. The member isn't emailed.</p>

			<h2 id="checkout">Checking an item out</h2>
			<p>There are two ways. Both record the loan on <?php $a( $lendings ); ?> and can email the member and the loan team.</p>
			<h3>From All packages (quickest)</h3>
			<ol>
				<li>Go to <?php $a( $objects ); ?> and find the item.</li>
				<li>In the <strong>Availability</strong> dropdown, pick <em>Checked Out</em>. A small box opens.</li>
				<li>Pick the <strong>Member</strong> (already picked if they requested it). Click the list and start typing a name to jump to it.</li>
				<li>Check the <strong>Pickup date</strong> and <strong>Return date</strong>. Click either date to open a calendar. The return date fills in <?php echo esc_html( $days ); ?> days after pickup.</li>
				<li>Add <strong>Notes</strong> if useful (for example "includes red dot finder"). Only the loan team sees them.</li>
				<li>Leave <strong>Email the member and the loan team</strong> ticked, and click <strong>Check out</strong>.</li>
			</ol>
			<h3>From the Check out page</h3>
			<p>Go to <?php $a( $checkout ); ?>, pick the item and the member, check the dates, and click <strong>Check out</strong>. Requested items are listed first and pick their member for you. Items already out or being repaired can't be picked.</p>
			<p class="taas-tip">Editing a loan on <?php $a( $lendings ); ?> does <strong>not</strong> send emails. Use one of the two ways above for a new checkout.</p>

			<h2 id="return">When an item comes back</h2>
			<p>Check the item over, then do one of these:</p>
			<ul>
				<li>On <?php $a( $objects ); ?>, set its <strong>Availability</strong> to <em>Returned</em>. It saves straight away.</li>
				<li>On <?php $a( $lendings ); ?>, tick the loan, pick <em>Mark as returned</em> from <strong>Bulk actions</strong>, and click <strong>Apply</strong>. This is handy for several items at once.</li>
			</ul>
			<p>If members are waiting for it, the first in line gets an email (see <a href="#waitlist">Wait lists</a>). Otherwise no email is sent.</p>

			<h2 id="waitlist">Wait lists</h2>
			<ul>
				<li>When a package is on loan or requested, its page offers members <strong>Join the wait list</strong>. They can see their place in line and leave at any time. If another unit with the same Package Number is available, the page points them to it instead.</li>
				<li>Everyone waiting for each package is listed in order under <strong>Wait Lists</strong> on <?php $a( $lendings ); ?>, with their email and phone numbers. The <strong>Wait List</strong> column shows how many are waiting.</li>
				<li>When you mark the package <em>Returned</em>, it's held for the first member in line and they get an email. The website shows <em>On hold</em>, and only they can request it. Requesting it, or having it checked out, takes them off the list.</li>
				<li>If they don't answer or no longer want it, click <strong>Remove</strong> next to their name. The next member in line then gets the email. There is no time limit on a hold.</li>
			</ul>
			<p class="taas-tip">You can still check a held package out to anyone. Look at the wait list first.</p>

			<h2 id="history">Package history</h2>
			<ul>
				<li><?php $a( $history ); ?> lists everyone who has had each package, newest first, with the dates and number of days. Pick a package or type a borrower's name to narrow it down.</li>
				<li>It keeps itself up to date. A checkout adds a line, and marking the package <em>Returned</em> or <em>Damaged needs repair</em> fills in the day it came back.</li>
				<li><strong>Edit</strong> changes a line's package, borrower or dates. <strong>Delete</strong> removes it from the history. Neither changes the loan on <?php $a( $lendings ); ?>, and a package that's still out has to be marked returned there.</li>
				<li>Deleting a loan on <?php $a( $lendings ); ?> also removes it from the history.</li>
			</ul>

			<h2 id="damaged">Damaged items</h2>
			<ol>
				<li>Set the item to <em>Damaged needs repair</em>, on <?php $a( $objects ); ?> or with the <strong>Bulk actions</strong> on <?php $a( $lendings ); ?>.</li>
				<li>The website shows <em>Being repaired</em>, and nobody can request or check it out.</li>
				<li>It's listed under <strong>Damaged</strong> on <?php $a( $lendings ); ?>. To record what's wrong, click <strong>Edit repair notes</strong> there and fill in <strong>Admin notes</strong>.</li>
				<li>Once it's fixed, set it to <em>Returned</em> and it's available again.</li>
			</ol>

			<h2 id="extend">Changing dates and late items</h2>
			<ul>
				<li><strong>To extend a loan or fix a date:</strong> on <?php $a( $lendings ); ?>, hover over the item name, click <em>Edit</em>, change the dates, and click <strong>Save</strong>. Changing the pickup date moves the return date to <?php echo esc_html( $days ); ?> days later; you can then change it by hand.</li>
				<li><strong>Late items:</strong> an item stays <em>Checked Out</em> after its return date until you mark it Returned. To find late items, sort <?php $a( $lendings ); ?> by <strong>Return Date</strong> and look for dates in the past.</li>
			</ul>

			<h2 id="members">Memberships and contact information</h2>
			<ul>
				<li>Borrowers have to stay TAAS members while they have equipment. <?php $a( $lendings ); ?> shows when each borrower's membership expires, in <strong style="color:#b32d2e">red</strong> if it has.</li>
				<li>Every morning, everyone who has a package is checked. If any membership has expired, you get one email listing them. You're only emailed once about each one, but the date stays red until they renew.</li>
				<li><em>Not on file</em> means no date was found for that member. Check their membership yourself.</li>
				<li><strong>Return Request</strong>, on a package that's checked out, emails the borrower after asking you to confirm. The date it was last sent is shown below the button. Nothing else changes: mark the package <em>Returned</em> when it comes back.</li>
				<li><strong>Contact</strong> shows the borrower's email, phone numbers and address. <strong>Print</strong> prints just that.</li>
			</ul>

			<h2 id="menu">The menu, item by item</h2>
			<table class="widefat striped">
				<tbody>
					<tr><th scope="row"><?php $a( $objects ); ?></th><td>Every item in the program, with its <strong>Package Number</strong> and <strong>Availability</strong> dropdown. Hover over an item to edit it.</td></tr>
					<tr><th scope="row"><?php $a( $lendings ); ?></th><td>Four sections, by Package Number: packages <strong>Checked Out</strong>, packages <strong>Requested</strong>, <strong>Wait Lists</strong>, and <strong>Damaged</strong> packages. In Checked Out, click a heading to sort by it, or hover over an item name to <em>Edit</em> or <em>Delete</em> a loan. <strong>Bulk actions:</strong> Delete, Mark as returned, Mark as damaged needs repair.</td></tr>
					<tr><th scope="row"><?php $a( $checkout ); ?></th><td>Check an item out to a member and send the emails.</td></tr>
					<tr><th scope="row"><?php $a( $history ); ?></th><td>Who had each package and when (see <a href="#history">Package history</a>).</td></tr>
					<tr><th scope="row"><?php $a( $add ); ?></th><td>Add a new item to the program.</td></tr>
					<tr><th scope="row"><?php $a( $cats ); ?></th><td>The groups items are sorted into on the website (Telescopes, Eyepieces, and so on).</td></tr>
					<tr><th scope="row">Restrict Access</th><td>From the Restrict Content Pro plugin, not the TAAS Loan Program. Sets which membership levels and roles can see loan items. Ask the site admin before changing it.</td></tr>
					<tr><th scope="row">Re-Order</th><td>From the Post Types Order plugin. Starts sorted by Package Number. Drag items up and down to set a custom order, then click <strong>Update</strong>.</td></tr>
					<tr><th scope="row"><?php $a( $equipment ); ?></th><td>Every telescope, eyepiece and accessory TAAS owns. Click an ID to edit it (see <a href="#items">Adding and editing items</a>).</td></tr>
					<tr><th scope="row"><?php $a( $assets ); ?></th><td>What the telescopes, eyepieces and accessories are worth, with a total for each. Click <strong>Download Excel file</strong> to save it. Items without a value aren't in the totals.</td></tr>
					<tr><th scope="row"><?php $a( $inventory ); ?></th><td>A printable list of everything in each telescope package (see <a href="#items">Adding and editing items</a>).</td></tr>
					<tr><th scope="row"><?php $a( $numbers ); ?></th><td>How many telescope packages there are by type, aperture and tracking (see <a href="#items">Adding and editing items</a>).</td></tr>
					<tr><th scope="row"><?php $a( $archive ); ?></th><td>Save all the data to a file, or put it back (see <a href="#archive">Archive</a>).</td></tr>
					<tr><th scope="row">Manual</th><td>This page.</td></tr>
				</tbody>
			</table>

			<h2 id="items">Adding and editing items</h2>
			<ol>
				<li>Go to <?php $a( $add ); ?> (or hover over an item on <?php $a( $objects ); ?> and click <em>Edit</em>).</li>
				<li><strong>Title:</strong> the item's name, for example "Apertura AD10 Dobsonian".</li>
				<li><strong>Description:</strong> the full details members see on the item's page. The first 30 words are shown in lists.</li>
				<li><strong>Featured image:</strong> the item's picture (in the right-hand column).</li>
				<li><strong>Package Number:</strong> the item's number (right-hand column), shown on <?php $a( $objects ); ?> and the item's page. Give units of the same item the same number.</li>
				<li><strong>Telescope:</strong> for telescopes and binoculars, pick the Type and Tracking and type the Aperture (right-hand column). <strong>Size</strong> and <strong>Weight</strong> help members plan how to carry it: type them with units, for example "50 x 16 x 16 in" and "60 lb". Leave them empty for anything else.</li>
				<li><strong>Categories:</strong> tick the group it belongs in (right-hand column).</li>
				<li>Click <strong>Publish</strong> (or <strong>Update</strong>).</li>
			</ol>
			<p><strong>Several of the same item?</strong> Add one entry per unit, named "Name #1", "Name #2" and so on, so each can be lent separately.</p>
			<p><strong>Removing an item:</strong> on <?php $a( $objects ); ?>, hover over it and click <em>Trash</em>. It disappears from the website.</p>
			<p><strong>Categories:</strong> the program starts with Telescopes, Premium Eyepieces and Accessories. On <?php $a( $cats ); ?> you can add, rename or describe a category. The website shows a picture for each category: its own picture if it has one, or else the sharpest picture of its items.</p>
			<p><strong>Equipment:</strong> <?php $a( $equipment ); ?> lists each piece of gear with its ID, package or location, and value. Click an ID to change or delete it, or <strong>Add equipment</strong> to add one. Equipment with a package's number is listed on that package's edit screen.</p>
			<p><strong>Inventory sheets:</strong> <?php $a( $inventory ); ?> lists everything that belongs in each telescope package. Click <em>Edit</em> to add, change, move or remove items, then <strong>Save sheet</strong>. Pick an ID for telescopes, eyepieces and accessories, or leave Item empty and type anything else. Click <em>Print</em> for one sheet or <strong>Print all</strong> for every package. Each sheet prints on one page, at most 4 inches wide and 6 inches high, with the items that have no ID at the bottom in two columns. On a Mac, press <strong>⌘P</strong> to print the page that opens. In the print window, leave Scale at 100%. Everything on the sheet, except the IDs, is shown under <strong>In this package</strong> on the package's website page. A package with no sheet shows its equipment there instead.</p>
			<p><strong>Telescope Numbers:</strong> <?php $a( $numbers ); ?> counts the telescope packages. It uses the Type, Aperture and Tracking in the <strong>Telescope</strong> box of each package's edit screen.</p>

			<h2 id="website">What members see on the website</h2>
			<ul>
				<li>The equipment list is on the page that has the <code>[taas_loan_items]</code> shortcode. It shows category cards; clicking one lists its items with a picture, a short description and, for members, the In / Out / Requested / Being repaired label. Visitors aren't shown what's in or out.</li>
				<li>When a package is on loan, members see when it can be recalled. Until the return date: "This package can be recalled on" that date. After it: "The package can be recalled and may be available in a few days."</li>
				<li>Shortcode options: <code>view="list"</code> (one list, no cards), <code>view="grid"</code> (picture cards grouped by category), <code>category="telescopes,eyepieces"</code> (only those categories, in that order), <code>status="no"</code> (hide the labels).</li>
				<li>There is also a shortcode for each group: <code>[taas_loan_members]</code> (a member's own loans, the equipment, and a <strong>Have a question?</strong> form at the bottom that emails you), <code>[taas_loan_non_members]</code> (the equipment, which anyone can see without logging in) and <code>[taas_loan_manager]</code> (links to every screen in this manual). They're listed in <?php $a( $settings ); ?>. The member and non-member pages each have their own explanation above the category pictures.</li>
				<li>Each item page shows the picture, the Package Number, the description, a telescope's type, aperture, tracking, size and weight, and a <strong>Request this item</strong> button for logged-in members when the item is available. Visitors get a <strong>Click here to join TAAS and borrow this item.</strong> button instead, which opens a box with Log in and Join TAAS buttons.</li>
				<li><strong>Reviews:</strong> only members who borrowed an item can leave a written review and star rating on its page. You can turn reviews off in <?php $a( $settings ); ?> (<em>Hide the comment form</em>).</li>
			</ul>

			<h2 id="emails">Emails</h2>
			<table class="widefat striped">
				<thead><tr><th>When</th><th>Who gets it</th><th>What it says</th></tr></thead>
				<tbody>
					<tr><td>A member requests an item</td><td>The Telescope Loan Program Manager email(s)</td><td>Who asked, for which item, and their email, mobile and home phone. Has an <em>Open the Loan Portal</em> button and a <em>Check it out to them</em> button. Replying goes to the member.</td></tr>
					<tr><td>A member requests an item</td><td>The member</td><td>Their request arrived and the Telescope Loan Program Manager will be in touch to arrange pickup. (Can be turned off in settings.)</td></tr>
					<tr><td>An item is checked out (with the email box ticked)</td><td>The member and the loan team</td><td>The item, the pickup date and the return date.</td></tr>
					<tr><td>A member joins a wait list</td><td>The member and the Telescope Loan Program Manager email(s)</td><td>The package and the member's place in line. The manager's email also has the member's email and phone numbers.</td></tr>
					<tr><td>A member sends a question from the member page</td><td>The Telescope Loan Program Manager email(s)</td><td>The question, and the member's email and phone numbers. Replying goes to the member.</td></tr>
					<tr><td>You click Return Request on Package Status</td><td>The borrower</td><td>Please return the package when convenient, and contact the Telescope Loan Program Manager to arrange a date, time and location. Replying reaches the loan team.</td></tr>
					<tr><td>A package with a wait list becomes available</td><td>The first member in line</td><td>It's their turn, the package is held for them, and how to request it or leave the list. Replying reaches the loan team.</td></tr>
					<tr><td>The first morning after the membership of someone who has a package expires</td><td>The Telescope Loan Program Manager email(s)</td><td>Who, when their membership expired, what they have, and their email and phone numbers.</td></tr>
				</tbody>
			</table>
			<p>No other emails are sent for returns, damage, or edits on the Package Status page.</p>

			<h2 id="settings">Settings</h2>
			<p>Found at <?php $a( $settings ); ?>.</p>
			<ul>
				<li><strong>Make TAAS Loan Program public:</strong> lets visitors see the equipment on a <code>[taas_loan_items]</code> page. A page with <code>[taas_loan_non_members]</code> is always public, and so are the item pages once there is one.</li>
				<li><strong>Hide the comment form:</strong> turns off reviews and ratings.</li>
				<li><strong>Join page</strong> and <strong>Login page:</strong> where the Join TAAS and Log in buttons go.</li>
				<li><strong>Telescope Loan Program Manager name:</strong> shown with the title in emails to members. Leave it empty to show only the title.</li>
				<li><strong>Telescope Loan Program Manager email:</strong> who gets request emails and checkout emails. Separate several addresses with commas.</li>
				<li><strong>Confirm requests to members:</strong> send members the "we got your request" email.</li>
				<li><strong>Send emails from:</strong> the address emails come from. Use an address at this site's domain so emails aren't marked as spam.</li>
				<li><strong>Phone fields:</strong> which Participants Database fields hold members' phone numbers. Members are matched by their WordPress account email.</li>
				<li><strong>Membership expiration date:</strong> where to find when a membership expires. Check that it shows the right place.</li>
				<li><strong>Send test email</strong> and <strong>Private test link:</strong> check that emails arrive (see <a href="#trouble">Troubleshooting</a>).</li>
				<li><strong>Delete all data</strong> (bottom of the page): removes every item, category and loan to start over with the three starting categories. Only site administrators see it.</li>
			</ul>
			<p class="taas-warn"><strong>Delete all data cannot be undone.</strong> Export an archive first.</p>

			<h2 id="archive">Archive</h2>
			<ul>
				<li>On <?php $a( $archive ); ?>, click <strong>Export</strong> to download everything in the loan program as one file: packages, loans, wait lists, history, equipment, inventory sheets, settings and pictures. Doing this regularly gives you something to go back to.</li>
				<li>The file has members' names and email addresses and who borrowed what. Keep it somewhere private.</li>
				<li><strong>Import</strong> puts the loan program back to how it was when the archive was made. It replaces everything that's there now, so only a site administrator can do it. Export first. No emails are sent.</li>
				<li>Members' accounts aren't in the archive. A loan whose member has no account any more keeps their name.</li>
			</ul>

			<h2 id="trouble">Troubleshooting</h2>
			<h3>Request emails aren't arriving</h3>
			<ol>
				<li>Check your spam folder.</li>
				<li>In <?php $a( $settings ); ?>, check the <strong>Telescope Loan Program Manager email</strong> and click <strong>Send test email</strong>.</li>
				<li>Still nothing? Open the <strong>Private test link</strong> and run the <strong>email check</strong>. It sends four versions, from very basic to the real email, and shows which ones got through. Pass that to the site admin.</li>
			</ol>
			<h3>The email has no phone numbers</h3>
			<p>The member's WordPress email doesn't match an entry in Participants Database. Update one so they match.</p>
			<h3>An item shows "Out" but it's on the shelf</h3>
			<p>It was never marked Returned. Set its Availability to <em>Returned</em> on <?php $a( $objects ); ?>.</p>
			<h3>"That item is checked out or needs repair"</h3>
			<p>You're trying to check out an item that's already out or being repaired. Mark it <em>Returned</em> first.</p>
			<h3>A member can't request an item</h3>
			<p>They must be logged in, and the item must show <em>In</em>. If someone else requested it or has it, the button is hidden.</p>
		</div>
		<?php
	}
}

TAAS_Loan_Manual::init();
