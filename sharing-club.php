<?php
/*
Plugin Name: TAAS Loan Program
Plugin URI: https://github.com/The-Albuquerque-Astronomical-Society/taas-loan
Update URI: false
Description: Share books, dvd, tools, toys or any object with your community. Your users can easily lend, borrow and rate items and you know who borrowed what. Based on the Sharing Club plugin (https://wordpress.org/plugins/sharing-club/) by Manu Z. (netdelight).
Author: Jim Fordice
Version: 2.15.1
Requires at least: 7.1
Requires PHP: 7.4
Text Domain: sharing-club
Domain Path: /languages/
*/
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/* dummy text for translation */
__('na', 'sharing-club');
__('available', 'sharing-club');
__('requested', 'sharing-club');

load_plugin_textdomain(
    'sharing-club',
    false,
    dirname( plugin_basename( __FILE__ ) ) . '/languages'
);

function scwp_validate_lending($item){
    $messages = array();
    foreach($item as $n=>$v){
        if($n=='comment_karma' && !preg_match("/^[0-5]?$/", $v) )$messages[] = __('Please enter a rating between 0 and 5 (or leave empty).', 'sharing-club');
        if($n=='comment_content' && !is_string($v))$messages[] = __('Please enter a valid comment.', 'sharing-club');
        if(($n=='comment_date'||$n=='comment_date_gmt') && $v!='00-00-0000'){
            list($dd, $mm, $yyyy) = explode('-', $v);
            if ( !@checkdate($mm,$dd,$yyyy) ) {
                    $messages[] = __('Please enter a valid date.', 'sharing-club');
            }
        }
    }
    
    if (empty($messages)) return true;
    return implode('<br />', $messages);
}

function scwp_generate_select($selector_id, $table, $selected = 0, $label = NULL, $where = NULL, $none = '') {
    global $wpdb;
    if($label==NULL)$label = $select_id;
    $query = "SELECT ID, $label AS label FROM ".$wpdb->$table;
    if($where)$query .= ' WHERE '.$where;
    $data = $wpdb->get_results($query);
    echo '<select name="'. $selector_id .'">';
    if ('' !== $none) echo '<option value="0">', esc_html($none), '</option>';
    foreach ($data as $r) {
        echo '<option value="', $r->ID, '"', $selected == $r->ID ? ' selected="selected"' : '', '>', $r->label, '</option>';
    }
    echo '</select>';
}

function scwp_plugin_activate() {
    if ( current_user_can( 'manage_options' ) ) {
        add_option('sharing-club_version', '1.2.2');
    }
    // Rebuild page addresses once, on the next page load, after the item type is registered.
    update_option( 'scwp_flush_rewrite_rules', 1 );
}
register_activation_hook( __FILE__, 'scwp_plugin_activate' );

function scwp_plugin_deactivate() {
    TAAS_Loan_Membership::unschedule();
    unregister_post_type( 'shared_item' );
    flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'scwp_plugin_deactivate' );

/**
 * Telescope icon for the admin menu (WordPress recolours it to match the menu).
 */
function scwp_menu_icon() {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><g fill="black">'
        . '<g transform="rotate(-25 10 8)"><rect x="5" y="6" width="10" height="4" rx="0.5"/><rect x="15.5" y="5.2" width="2.5" height="5.6" rx="0.5"/><rect x="2.2" y="6.8" width="2.3" height="2.4" rx="0.4"/></g>'
        . '<path d="M9.3 10.4 5 18.6h1.7l3.3-6.2 3.3 6.2H15l-4.3-8.2z"/><rect x="9.3" y="11" width="1.4" height="7.6"/>'
        . '</g></svg>';
    return 'data:image/svg+xml;base64,' . base64_encode( $svg );
}

/**
 * Put the TAAS Loan Program menu in a sensible order: everyday loan work
 * first, then the catalogue, then other plugins' items, then Archive and the Manual.
 *
 * Runs on the 'custom_menu_order' filter, which WordPress applies after every
 * plugin has added its menu items, so nothing gets added after we sort.
 *
 * @param bool $custom Passed through unchanged.
 * @return bool
 */
function scwp_sort_menu( $custom ) {
    global $submenu;
    $parent = 'edit.php?post_type=shared_item';
    if ( empty( $submenu[ $parent ] ) ) {
        return $custom;
    }
    // Known items, in order. Anything else (other plugins) goes before Archive.
    $order = array(
        'edit.php?post_type=shared_item'     => 10,
        'display_lending_table'              => 20,
        'taas_loan_checkout'                 => 30,
        'post-new.php?post_type=shared_item' => 40,
        'taxonomy=shared_item_category'      => 50,
        'taas-package-history'               => 35,
        'taas-equipment'                     => 55,
        'taas-inventory'                     => 56,
        'taas-telescope-numbers'             => 57,
        'taas-loan-archive'                  => 92,
        'taas_loan_manual'                   => 95,
    );
    $rows = array();
    $n    = 0;
    foreach ( $submenu[ $parent ] as $entry ) {
        $slug = isset( $entry[2] ) ? $entry[2] : '';
        $rank = 60;
        foreach ( $order as $match => $value ) {
            if ( $slug === $match || ( 0 === strpos( $match, 'taxonomy=' ) && false !== strpos( $slug, $match ) ) ) {
                $rank = $value;
                break;
            }
        }
        $rows[] = array( $rank, $n++, $entry );
    }
    usort( $rows, function ( $a, $b ) {
        return ( $a[0] - $b[0] ) ?: ( $a[1] - $b[1] );
    } );
    $submenu[ $parent ] = array_column( $rows, 2 );
    return $custom;
}
add_filter( 'custom_menu_order', 'scwp_sort_menu', PHP_INT_MAX );

/**
 * Add the starting categories, once.
 *
 * Runs after an update too, not only on activation. The option remembers it was
 * done, so a category that is later renamed or deleted doesn't come back. "Delete
 * all data" clears the option to start over.
 */
function scwp_add_default_categories() {
    // add_option() is false if another page load got here first.
    if ( get_option( 'taas_loan_default_categories' ) || ! add_option( 'taas_loan_default_categories', 1 ) ) {
        return;
    }
    // The website shows categories in the order they were added.
    foreach ( array( 'Telescopes', 'Premium Eyepieces', 'Accessories' ) as $name ) {
        if ( ! term_exists( $name, 'shared_item_category' ) ) {
            wp_insert_term( $name, 'shared_item_category' );
        }
    }
}

function scwp_init() {
    //if ( current_user_can( 'manage_options' ) ) {
        $object = array(
            'label' => __('Packages', 'sharing-club'),
            'labels' => array(
              'name' => __('TAAS Loan Program', 'sharing-club'),
              'singular_name' => __('Package', 'sharing-club'),
              'all_items' => __('All packages', 'sharing-club'),
              'add_new_item' => __('Add package', 'sharing-club'),
              'edit_item' => __('Edit package', 'sharing-club'),
              'new_item' => __('New package', 'sharing-club'),
              'view_item' => __('View package', 'sharing-club'),
              'search_items' => __('Search package', 'sharing-club'),
              'not_found' => __('Package not found', 'sharing-club'),
              'not_found_in_trash'=> __('Trashed package not found', 'sharing-club'),
              // this is the menu label :
              'add_new' => __('Add package', 'sharing-club'),
              ),
            'menu_icon' => scwp_menu_icon(),
            'public' => true,
            'publicly_queryable' => true,
            'has_archive' => true,
            'rewrite' => array('slug' => 'shared_item'),
            'supports' => array(
                'title',
                'editor',
                'thumbnail',
                'excerpt',
                'custom-fields'
            ),
            // meta capabilities (enable roles customization)
            // see https://wordpress.stackexchange.com/questions/14553/allow-member-to-have-access-to-custom-post-type-only-permission-to-only-edit-th
            'capability_type' => 'shared_item',
            'capabilities' => array(
                'edit_post' => 'edit_shared_item',
                'edit_posts' => 'edit_shared_item',
                'edit_others_posts' => 'edit_other_shared_item',
                'publish_posts' => 'publish_shared_item',
                'read_post' => 'read_shared_item',
                'read_private_posts' => 'read_private_shared_item',
                'delete_post' => 'delete_shared_item',
                'delete_posts' => 'delete_shared_item'
            ),            
        );
    
        function scwp_admin_init(){
            $role = get_role( 'administrator' );
            $role->add_cap( 'publish_shared_item' );
            $role->add_cap( 'edit_shared_item' );
            $role->add_cap( 'edit_others_shared_item' );
            $role->add_cap( 'delete_shared_item' );
            $role->add_cap( 'delete_others_shared_item' );
            $role->add_cap( 'read_private_shared_item' );
        }

        add_action('admin_init', 'scwp_admin_init');

        register_post_type('shared_item', $object);

        register_taxonomy(
            'shared_item_category',
            'shared_item',
            array(
                'label' => __('Categories'),
                'labels' => array(
                    'name' => __('Categories'),
                    'singular_name' => __('Category'),
                    'all_items' => __('All categories'),
                    'edit_item' => __('Edit category'),
                    'view_item' => __('View category'),
                    'update_item' =>  __('Update category'),
                    'add_new_item' =>  __('Add category'),
                    'new_item_name' =>  __('New category'),
                    'search_items' =>  __('Search categories'),
                    'popular_items' =>  __('Popular categories')
                ),
                'hierarchical' => true,
                'show_admin_column' => true,
                // The manager role can't edit posts, so don't use WordPress's own category capabilities.
                'capabilities' => array(
                    'manage_terms' => TAAS_Loan_Access::CAP,
                    'edit_terms' => TAAS_Loan_Access::CAP,
                    'delete_terms' => TAAS_Loan_Access::CAP,
                    'assign_terms' => 'edit_shared_item',
                ),
            )
        );

        register_taxonomy_for_object_type( 'shared_item_category', 'shared_item' );
        scwp_add_default_categories();

        // Rebuild page addresses only right after activation, not on every page load.
        if ( get_option( 'scwp_flush_rewrite_rules' ) ) {
            delete_option( 'scwp_flush_rewrite_rules' );
            flush_rewrite_rules( false );
        }
    //}
}
add_action('init', 'scwp_init');

function scwp_display_lending_table(){
    require_once plugin_dir_path( __FILE__ ) . 'admin-lending-table-display.php';
}
function scwp_display_lending_form(){
    if ( current_user_can( TAAS_Loan_Access::CAP ) ) {
        require_once plugin_dir_path( __FILE__ ) . 'admin-lending-form-display.php';
    }
}
function scwp_add_menu_item(){
    if ( current_user_can( TAAS_Loan_Access::CAP ) ) {
        add_submenu_page(
            'edit.php?post_type=shared_item', 
            __('Package Status', 'sharing-club'), 
            __('Package Status', 'sharing-club'), 
            TAAS_Loan_Access::CAP, 
            'display_lending_table', 
            'scwp_display_lending_table'
        );
        add_submenu_page(
            null, // parent slug
            __('Lending form', 'sharing-club'),     // page title
            __('Lending form', 'sharing-club'),     // menu title
            TAAS_Loan_Access::CAP,   // capability
            'display_lending_form',     // menu slug
            'scwp_display_lending_form' // callback function
        );
    }
}
add_action('admin_menu', 'scwp_add_menu_item');

// add an excerpt column
function shared_item_columns($columns) {
	$new_columns = array(
        'note' => __('Excerpt'),
	);
    return array_merge($columns, $new_columns);
}
add_filter('manage_shared_item_posts_columns' , 'shared_item_columns');

function display_shared_item_columns( $column, $post_id ) {
    if ($column == 'note'){
        echo get_post_field( 'post_excerpt', $post_id );
    }
}
add_action( 'manage_posts_custom_column' , 'display_shared_item_columns', 10, 2 );

// exclude custom comments from regular comments
add_filter( 'comments_clauses', 'scwp_exclude_comments', 10, 1);
function scwp_exclude_comments( $clauses ) {
    // Hide loans and wait list entries
    $clauses['where'] .= ' AND comment_type NOT IN ("lending", "taas_waitlist")';   
    return $clauses;
}




/* FRONT END */

/* Filter the single_template & archive_template with our custom function*/
function scwp_custom_post_templates($template) {
    global $post;
    $archive_page = 'archive-shared_item.php';
    $single_page = 'single-shared_item.php';
    $exists_in_theme = locate_template(array($archive_page, $single_page), false);
    if ( $exists_in_theme != '' ) {
        $template = $exists_in_theme;
    }else{
        TAAS_Loan_Shortcodes::enqueue_style();
        wp_enqueue_script( 'scwp-public', plugin_dir_url( __FILE__ ) . 'js/lending-library-public.js', array( 'jquery', 'jquery-ui-datepicker' ) );
        if ( is_post_type_archive ( 'shared_item' ) ) {
            /* Checks for archive template */
            if(file_exists(plugin_dir_path( __FILE__ ).'/templates/'.$archive_page ))
                $template =  plugin_dir_path( __FILE__ ).'/templates/'.$archive_page;
        }else if ($post->post_type == 'shared_item'){
            /* Checks for single template */
            if(file_exists(plugin_dir_path( __FILE__ ).'/templates/'.$single_page))
                $template = plugin_dir_path( __FILE__ ).'/templates/'.$single_page;
        }
    }

    return $template;
}
add_filter('single_template',   'scwp_custom_post_templates');
add_filter('archive_template',  'scwp_custom_post_templates' ) ;


function scwp_process_data(){
    if(is_user_logged_in()){
        global $post, $wpdb;
        if(isset($_POST['comment_ID']) || isset($_POST['iwantit'])){
            if( $post->post_type == 'shared_item' && is_user_logged_in() ){
                if(isset($_REQUEST['iwantit']) && isset( $_POST['booking_nonce'] ) && wp_verify_nonce( $_POST['booking_nonce'], 'booking' ) && TAAS_Loan_Waitlist::can_request( get_the_ID(), get_current_user_id() )){
                    $wpdb->insert( $wpdb->comments, array('user_id'=>get_current_user_id(), 'comment_post_ID'=>get_the_ID(), 'comment_type'=>'lending'));
                    TAAS_Loan_Waitlist::loan_changed( (int) $wpdb->insert_id, 'requested' );
                    // Tell the Telescope Loan Program Manager, with the member's contact details.
                    TAAS_Loan_Notify::send_request( get_the_ID(), get_current_user_id() );
                    header('Location: '.$_SERVER['REQUEST_URI']);
                }
                if((isset($_POST['comment_karma']) || isset($_POST['comment_content']) ) && wp_verify_nonce( $_POST['review_nonce'], 'review' )){
                    // sanitized data
                    $comment_ID = intval($_POST['comment_ID']);
                    $vars = array('comment_type'=>'lending');
                    if(isset($_POST['comment_karma']))  $vars['comment_karma']  = preg_replace('([^0-5])', '', $_POST['comment_karma']);
                    if(isset($_POST['comment_content'])) $vars['comment_content'] = sanitize_text_field($_POST['comment_content']);
                    $validation = scwp_validate_lending($vars);
                    if($validation){
                        // Only the member's own loan record can be reviewed.
                        $wpdb->update( $wpdb->comments, $vars, array('comment_ID'=>$comment_ID, 'user_id'=>get_current_user_id(), 'comment_type'=>'lending'));
                    }else{
                        echo $validation;
                        exit();
                    }
                }
            }
            wp_redirect( $_SERVER['REQUEST_URI'] );
            exit();
        }
    }
}
add_action( 'template_redirect', 'scwp_process_data' );

// MANAGER ROLE, AND MEMBER, NON-MEMBER AND MANAGER PAGES
require_once plugin_dir_path( __FILE__ ) . 'access.php';

// ADMIN OPTION PAGE
require_once plugin_dir_path( __FILE__ ) . 'admin-options.php';

// EQUIPMENT DATABASE
require_once plugin_dir_path( __FILE__ ) . 'equipment.php';

// PACKAGE STATUS PAGE
require_once plugin_dir_path( __FILE__ ) . 'package-status.php';

// ASSET INVENTORY
require_once plugin_dir_path( __FILE__ ) . 'asset-inventory.php';

// PACKAGE HISTORY
require_once plugin_dir_path( __FILE__ ) . 'history.php';

// TELESCOPE DETAILS AND NUMBERS
require_once plugin_dir_path( __FILE__ ) . 'telescopes.php';

// INVENTORY SHEETS
require_once plugin_dir_path( __FILE__ ) . 'inventory.php';

// PACKAGE NUMBERS
require_once plugin_dir_path( __FILE__ ) . 'package-number.php';

// SHORTCODES
require_once plugin_dir_path( __FILE__ ) . 'shortcodes.php';

// LOAN REQUEST EMAILS
require_once plugin_dir_path( __FILE__ ) . 'loan-notify.php';

// QUESTION FORM ON THE MEMBER PAGE
require_once plugin_dir_path( __FILE__ ) . 'member-question.php';

// RETURN REQUEST BUTTON ON LENDINGS
require_once plugin_dir_path( __FILE__ ) . 'return-request.php';

// CHECK OUT AN ITEM
require_once plugin_dir_path( __FILE__ ) . 'loan-checkout.php';

// AVAILABILITY DROPDOWN ON ALL PACKAGES
require_once plugin_dir_path( __FILE__ ) . 'loan-availability.php';

// SORTING ON ALL PACKAGES
require_once plugin_dir_path( __FILE__ ) . 'object-sorting.php';

// WAIT LISTS
require_once plugin_dir_path( __FILE__ ) . 'wait-list.php';

// MANUAL PAGE
require_once plugin_dir_path( __FILE__ ) . 'loan-manual.php';

// BORROWERS' MEMBERSHIPS
require_once plugin_dir_path( __FILE__ ) . 'membership.php';

// EXPORT AND IMPORT ARCHIVES
require_once plugin_dir_path( __FILE__ ) . 'archive.php';

// DELETE ALL DATA
require_once plugin_dir_path( __FILE__ ) . 'reset-data.php';

