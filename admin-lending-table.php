<?php
if ( ! defined( 'ABSPATH' ) || !is_user_logged_in() ) exit; // Exit if accessed directly

if(!class_exists('WP_List_Table')){
    require_once( ABSPATH . 'wp-admin/includes/class-wp-list-table.php' );
}

class Lending_Table extends WP_List_Table {
    /** Post ID => members waiting for its package. */
    private $waiting = array();
    /** Post ID => its latest loan. */
    private $latest = array();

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
            case 'user_nicename':
                // Older and imported loans can have a name but no member account.
                return esc_html(null !== $item->user_nicename ? $item->user_nicename : $item->comment_author);
            case 'availability':
                $labels = array( 'requested' => __( 'Requested', 'sharing-club' ) ) + TAAS_Loan_Shortcodes::states();
                return esc_html( $labels[ $item->availability ] );
            default:
                //return print_r($item,true); //Show the whole array for troubleshooting purposes
                return $item->$column_name;
        }
    }
    
    function column_expires($item){
        return TAAS_Loan_Membership::shown_html($item->expires);
    }

    function column_contact($item){
        return TAAS_Loan_Membership::button($item);
    }

    // Shown on each package's latest loan only, not on its past ones.
    function column_waitlist($item){
        $id = (int) $item->item_id;
        if (empty($this->waiting[$id]) || !isset($this->latest[$id]) || $this->latest[$id]['id'] !== (int) $item->ID) {
            return '—';
        }
        /* translators: %d: number of members waiting. */
        return '<a href="#taas-wait-lists">' . esc_html(sprintf(__('%d waiting', 'sharing-club'), $this->waiting[$id])) . '</a>';
    }

    function get_columns(){
        $columns = array(
            'cb'        => '<input type="checkbox" />', //Render a checkbox instead of text
            'name'     => __('Package', 'sharing-club'),
            'user_nicename' => __('User', 'sharing-club'),
            'expires' => __('Membership expires', 'sharing-club'),
            'contact' => __('Contact', 'sharing-club'),
            'fr_date_start' => __('Lending date', 'sharing-club'),
            'fr_date_end' => __('Return date', 'sharing-club'),
            'availability' => __('Availability', 'sharing-club'),
            'waitlist' => __('Wait List', 'sharing-club'),
            'note' => __('Admin notes', 'sharing-club'),
        );
        return $columns;
    }
    function get_sortable_columns() {
        $sortable_columns = array(
            'name'     => array('name',false),
            'user_nicename'     => array('user_nicename',false),
            'fr_date_start'     => array('fr_date_start',false),
            'fr_date_end'     => array('fr_date_end',false),
            'availability'     => array('availability',false),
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
        return sprintf('%1$s <span style="color:silver">(id:%2$s)</span>%3$s',
            /*$1%s*/ $item->name,
            /*$2%s*/ $item->ID,
            /*$3%s*/ $this->row_actions($actions)
        );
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
        
        $columns_sql = array(
            'name'          => 'name',
            'user_nicename' => 'user_nicename',
            'fr_date_start' => 'lending.comment_date',
            'fr_date_end'   => 'lending.comment_date_gmt',
            'note'          => 'note',
        );
        $orderby = (!empty($_REQUEST['orderby'])) ? sanitize_key($_REQUEST['orderby']) : '';
        $order   = (!empty($_REQUEST['order']) && 'asc' === strtolower($_REQUEST['order'])) ? 'ASC' : 'DESC';
        $sort    = isset($columns_sql[$orderby]) ? $columns_sql[$orderby] : 'lending.comment_date_gmt';

        $query = $wpdb->prepare("SELECT lending.comment_ID AS ID, lending.comment_post_ID AS item_id, users.user_nicename, objects.post_title AS name, lending.comment_agent AS note, lending.comment_author, lending.comment_author_email, lending.user_id, lending.comment_date, lending.comment_date_gmt,
        DATE_FORMAT(lending.comment_date, '%%d/%%m/%%Y') AS fr_date_start, DATE_FORMAT(lending.comment_date_gmt, '%%d/%%m/%%Y') AS fr_date_end, meta.meta_value AS state
        FROM ".$wpdb->comments." AS lending
        LEFT JOIN ".$wpdb->posts." AS objects ON (objects.ID = lending.comment_post_ID)
        LEFT JOIN ".$wpdb->users." AS users ON (users.ID = lending.user_id)
        LEFT JOIN ".$wpdb->commentmeta." AS meta ON (meta.comment_id = lending.comment_ID AND meta.meta_key = %s)
        WHERE objects.post_type = 'shared_item' AND lending.comment_type = 'lending'
        ORDER BY $sort $order", TAAS_Loan_Shortcodes::STATE_META);
        $data = $wpdb->get_results($query);
        foreach ($data as $row) {
            $row->availability = TAAS_Loan_Shortcodes::lending_state($row->comment_date, $row->comment_date_gmt, (string) $row->state);
        }

        // Requests first, then items out, needing repair, and returned.
        $rank = array('requested' => 0, 'out' => 1, 'damaged' => 2, 'returned' => 3);
        if ('availability' === $orderby) {
            usort($data, function ($a, $b) use ($rank, $order) {
                $cmp = $rank[$a->availability] - $rank[$b->availability];
                return 'ASC' === $order ? $cmp : -$cmp;
            });
        } elseif ('expires' === $orderby) {
            // Dates that aren't on file always go last.
            usort($data, function ($a, $b) use ($order) {
                $a = TAAS_Loan_Membership::expires($a->user_id);
                $b = TAAS_Loan_Membership::expires($b->user_id);
                if ('' === $a || '' === $b) {
                    return ('' === $a) <=> ('' === $b);
                }
                return 'ASC' === $order ? strcmp($a, $b) : strcmp($b, $a);
            });
        } elseif ('' === $orderby) {
            // Keeps the date order within each group.
            uksort($data, function ($a, $b) use ($data, $rank) {
                return ($rank[$data[$a]->availability] - $rank[$data[$b]->availability]) ?: ($a - $b);
            });
            $data = array_values($data);
        }

        $current_page = $this->get_pagenum();
        $total_items = count($data);
        
        
        $data = array_slice($data,(($current_page-1)*$per_page),$per_page);

        foreach ($data as $row) {
            $row->expires = TAAS_Loan_Membership::expires($row->user_id);
        }

        $this->items = $data;
        $this->waiting = TAAS_Loan_Waitlist::counts();
        $this->latest = TAAS_Loan_Shortcodes::loans();
        
        $this->set_pagination_args( array(
            'total_items' => $total_items,                  //WE have to calculate the total number of items
            'per_page'    => $per_page,                     //WE have to determine how many items to show on a page
            'total_pages' => ceil($total_items/$per_page)   //WE have to calculate the total number of pages
        ) );
    }


}