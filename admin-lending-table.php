<?php
if ( ! defined( 'ABSPATH' ) || !is_user_logged_in() ) exit; // Exit if accessed directly

if(!class_exists('WP_List_Table')){
    require_once( ABSPATH . 'wp-admin/includes/class-wp-list-table.php' );
}

class Lending_Table extends WP_List_Table {
    /** Post ID => members waiting for its package. */
    private $waiting = array();

    function __construct(){
        global $status, $page;
                
        //Set parent defaults
        parent::__construct( array(
            'singular'  => 'lending',     //singular name of the listed records
            'plural'    => 'lendings',    //plural name of the listed records
            'ajax'      => false        //does this table support ajax?
        ) );
        
    }

    function column_cb($item){
        return sprintf(
            '<input type="checkbox" name="%1$s[]" value="%2$s" />',
            /*$1%s*/ $this->_args['singular'],  //Let's simply repurpose the table's singular label ("movie")
            /*$2%s*/ $item->ID                //The value of the checkbox should be the record's id
        );
    }
    function column_default($item, $column_name){
        switch($column_name){
            case 'number':
            case 'user':
            case 'fr_date_end':
                return esc_html('' !== $item->$column_name ? $item->$column_name : '—');
            default:
                return esc_html($item->$column_name);
        }
    }
    
    function column_expires($item){
        return TAAS_Loan_Membership::shown_html($item->expires);
    }

    function column_contact($item){
        return TAAS_Loan_Membership::button($item);
    }

    function column_return_request($item){
        return TAAS_Loan_Return_Request::button($item);
    }

    function column_waitlist($item){
        $id = (int) $item->item_id;
        if (empty($this->waiting[$id])) {
            return '—';
        }
        /* translators: %d: number of members waiting. */
        return '<a href="#taas-wait-lists">' . esc_html(sprintf(__('%d waiting', 'sharing-club'), $this->waiting[$id])) . '</a>';
    }

    function get_columns(){
        $columns = array(
            'cb'        => '<input type="checkbox" />', //Render a checkbox instead of text
            'name'     => __('Package', 'sharing-club'),
            'number' => __('Package Number', 'sharing-club'),
            'user' => __('User', 'sharing-club'),
            'expires' => __('Membership Expires', 'sharing-club'),
            'fr_date_start' => __('Lending Date', 'sharing-club'),
            'fr_date_end' => __('Return Date', 'sharing-club'),
            'waitlist' => __('Wait List', 'sharing-club'),
            'note' => __('Admin Notes', 'sharing-club'),
            'return_request' => __('Return Request', 'sharing-club'),
            'contact' => __('Contact', 'sharing-club'),
        );
        return $columns;
    }
    function get_sortable_columns() {
        $sortable_columns = array(
            'name'     => array('name',false),
            // The list starts sorted by this one.
            'number'     => array('number',false,__('Package Number', 'sharing-club'),__('Table ordered by Package Number.', 'sharing-club'),'asc'),
            'user'     => array('user',false),
            'fr_date_start'     => array('fr_date_start',false),
            'fr_date_end'     => array('fr_date_end',false),
            'expires'     => array('expires',false),
            'note' => array('note',false),
        );
        return $sortable_columns;
    }
    function column_name($item){
        
        //Build row actions
        $actions = array(
            'edit'      => sprintf('<a href="?page=%s&action=%s&ID=%d&post_type=shared_item">%s</a>','display_lending_form','edit',$item->ID, __('Edit', 'sharing-club')),
            'delete'    => sprintf('<a href="?page=%s&action=%s&lending[0]=%d&post_type=shared_item">%s</a>','display_lending_table','delete',$item->ID, __('Delete', 'sharing-club')),
        );
        
        //Return the title contents
        return esc_html($item->name) . $this->row_actions($actions);
    }

    function no_items() {
        esc_html_e('No packages are checked out.', 'sharing-club');
    }
    
    function get_bulk_actions() {
        $actions = array(
            'delete' => __('Delete', 'sharing-club'),
            'return'    => __('Mark as returned', 'sharing-club'),
            'damaged'   => __('Mark as damaged needs repair', 'sharing-club'),
        );
        return $actions;
    }

    function process_bulk_action() {
        global $wpdb;
        $table_name = sanitize_key($wpdb->comments); // do not forget about tables prefix
        // sanitize request arg
        $ids = isset($_REQUEST[$this->_args['singular']]) ? preg_replace('([^0-9,])', '', $_REQUEST[$this->_args['singular']]) : array();
        if (!is_array($ids)) {
            $ids = explode(',', $ids);
            foreach($ids as $n=>$v)$ids[$n] = intval($v);
        }
        $ids = implode(',', $ids);
        if ('delete' === $this->current_action()) {
            if (!empty($ids)) {
                $item_ids = $wpdb->get_col("SELECT DISTINCT comment_post_ID FROM $table_name WHERE comment_ID IN($ids) AND comment_type = 'lending'");
                $wpdb->query("DELETE FROM $table_name WHERE comment_ID IN($ids)");
                $wpdb->query("DELETE FROM {$wpdb->commentmeta} WHERE comment_id IN($ids)");
                array_map(array('TAAS_Loan_History', 'loan_deleted'), array_map('intval', explode(',', $ids)));
                // Deleting a loan or request can free the package for the next member waiting.
                foreach ($item_ids as $item_id) {
                    TAAS_Loan_Waitlist::notify_next((int) $item_id);
                }
            }
        }else if (in_array($this->current_action(), array('return', 'damaged'), true)) {
            $state = 'return' === $this->current_action() ? 'returned' : 'damaged';
            foreach (array_filter(array_map('intval', explode(',', $ids))) as $id) {
                TAAS_Loan_Shortcodes::set_state($id, $state);
            }
        }
        
        
    }

    
    function prepare_items() {
        global $wpdb; //This is used only if making any database queries

        /**
         * First, lets decide how many records per page to show
         */
        $per_page = 20;
        
        $columns = $this->get_columns();
        $hidden = array();
        $sortable = $this->get_sortable_columns();

        $this->_column_headers = array($columns, $hidden, $sortable);
        $this->process_bulk_action();
        
        // Column => what it's sorted by.
        $sorts = array(
            'name'          => 'name',
            'number'        => 'number',
            'user'          => 'user',
            'expires'       => 'expires',
            'fr_date_start' => 'comment_date',
            'fr_date_end'   => 'comment_date_gmt',
            'note'          => 'note',
        );
        $orderby = (!empty($_REQUEST['orderby'])) ? sanitize_key($_REQUEST['orderby']) : '';
        $sort    = isset($sorts[$orderby]) ? $sorts[$orderby] : 'number';
        $desc    = isset($sorts[$orderby]) && !empty($_REQUEST['order']) && 'desc' === strtolower($_REQUEST['order']);

        // Only packages that are checked out now, going by each one's latest loan like the website does.
        $out = wp_list_pluck(wp_list_filter(TAAS_Loan_Shortcodes::loans(), array('status' => 'out')), 'id');
        $ids = implode(',', array_map('intval', $out));
        $data = !$ids ? array() : $wpdb->get_results("SELECT lending.comment_ID AS ID, lending.comment_post_ID AS item_id, objects.post_title AS name, lending.comment_agent AS note, lending.comment_author, lending.comment_author_email, lending.user_id, lending.comment_date, lending.comment_date_gmt
        FROM ".$wpdb->comments." AS lending
        INNER JOIN ".$wpdb->posts." AS objects ON (objects.ID = lending.comment_post_ID)
        WHERE objects.post_type = 'shared_item' AND lending.comment_ID IN ($ids)");
        foreach ($data as $row) {
            $row->availability = 'out';
            $row->fr_date_start = mysql2date(TAAS_Loan_Shortcodes::DATE_FORMAT, $row->comment_date);
            // Older loans can have no return date.
            $row->fr_date_end = 0 === strpos($row->comment_date_gmt, '0000') ? '' : mysql2date(TAAS_Loan_Shortcodes::DATE_FORMAT, $row->comment_date_gmt);
            $row->number = TAAS_Loan_Package::get($row->item_id);
            $row->user = TAAS_Loan_Notify::last_first(get_userdata((int) $row->user_id), (string) $row->comment_author);
            $row->expires = TAAS_Loan_Membership::expires($row->user_id);
        }

        usort($data, function ($a, $b) use ($sort, $desc) {
            $x = (string) $a->$sort;
            $y = (string) $b->$sort;
            // Empty ones go last in both directions.
            if (('' === $x) !== ('' === $y)) {
                return '' === $x ? 1 : -1;
            }
            // Natural order, so 9 comes before 10.
            $cmp = strnatcasecmp($x, $y);
            $cmp = $desc ? -$cmp : $cmp;
            return $cmp ?: (strnatcasecmp($a->name, $b->name) ?: $a->ID - $b->ID);
        });

        $current_page = $this->get_pagenum();
        $total_items = count($data);
        
        
        $data = array_slice($data,(($current_page-1)*$per_page),$per_page);

        $this->items = $data;
        $this->waiting = TAAS_Loan_Waitlist::counts();
        
        $this->set_pagination_args( array(
            'total_items' => $total_items,                  //WE have to calculate the total number of items
            'per_page'    => $per_page,                     //WE have to determine how many items to show on a page
            'total_pages' => ceil($total_items/$per_page)   //WE have to calculate the total number of pages
        ) );
    }


}