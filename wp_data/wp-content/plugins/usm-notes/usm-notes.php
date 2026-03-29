<?php
/**
 * Plugin Name: USM Notes
 * Plugin URI:  https://usm.md
 * Description: Добавляет раздел «Заметки» с приоритетами и датой напоминания.
 * Version:     1.0.0
 * Author:      Daniil Socolov
 * Author URI:  https://usm.md
 * License:     GPL-2.0+
 * Text Domain: usm-notes
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Запрет прямого доступа к файлу
}

function usm_notes_register_cpt() {
    $labels = array(
        'name'               => 'Заметки',
        'singular_name'      => 'Заметка',
        'add_new'            => 'Добавить заметку',
        'add_new_item'       => 'Добавить новую заметку',
        'edit_item'          => 'Редактировать заметку',
        'new_item'           => 'Новая заметка',
        'view_item'          => 'Просмотр заметки',
        'search_items'       => 'Поиск заметок',
        'not_found'          => 'Заметок не найдено',
        'not_found_in_trash' => 'В корзине заметок нет',
        'menu_name'          => 'Заметки',
    );

    $args = array(
        'labels'             => $labels,
        'public'             => true,
        'has_archive'        => true,
        'supports'           => array( 'title', 'editor', 'author', 'thumbnail' ),
        'menu_icon'          => 'dashicons-sticky',
        'show_in_rest'       => true,
        'rewrite'            => array( 'slug' => 'notes' ),
    );

    register_post_type( 'usm_note', $args );
}
add_action( 'init', 'usm_notes_register_cpt' );

function usm_notes_register_taxonomy() {
    $labels = array(
        'name'              => 'Приоритеты',
        'singular_name'     => 'Приоритет',
        'search_items'      => 'Поиск приоритетов',
        'all_items'         => 'Все приоритеты',
        'parent_item'       => 'Родительский приоритет',
        'parent_item_colon' => 'Родительский приоритет:',
        'edit_item'         => 'Редактировать приоритет',
        'update_item'       => 'Обновить приоритет',
        'add_new_item'      => 'Добавить приоритет',
        'new_item_name'     => 'Новый приоритет',
        'menu_name'         => 'Приоритеты',
    );

    $args = array(
        'labels'            => $labels,
        'hierarchical'      => true,   // как категории, не теги
        'public'            => true,
        'show_ui'           => true,
        'show_admin_column' => true,   // колонка в списке заметок
        'show_in_rest'      => true,
        'rewrite'           => array( 'slug' => 'priority' ),
    );

    register_taxonomy( 'usm_priority', array( 'usm_note' ), $args );
}
add_action( 'init', 'usm_notes_register_taxonomy' );

// =============================================
// ШАГ 5: Метабокс — Due Date
// =============================================

// 5.1 — Регистрация метабокса
function usm_notes_add_metabox() {
    add_meta_box(
        'usm_due_date',
        'Дата напоминания (Due Date)',
        'usm_notes_metabox_callback',
        'usm_note',
        'side',
        'high'
    );
}
add_action( 'add_meta_boxes', 'usm_notes_add_metabox' );

// 5.2 — Содержимое метабокса
function usm_notes_metabox_callback( $post ) {
    // Nonce для безопасности
    wp_nonce_field( 'usm_save_due_date', 'usm_due_date_nonce' );

    $due_date = get_post_meta( $post->ID, '_usm_due_date', true );
    $today    = date( 'Y-m-d' );
    ?>
    <p>
        <label for="usm_due_date"><strong>Выберите дату:</strong></label><br>
        <input
            type="date"
            id="usm_due_date"
            name="usm_due_date"
            value="<?php echo esc_attr( $due_date ); ?>"
            min="<?php echo esc_attr( $today ); ?>"
            style="width:100%; margin-top:5px;"
            required
        >
    </p>
    <?php
    // Показываем ошибку если она была сохранена
    $error = get_transient( 'usm_due_date_error_' . $post->ID );
    if ( $error ) {
        echo '<p style="color:#cc0000; font-size:12px;">' . esc_html( $error ) . '</p>';
        delete_transient( 'usm_due_date_error_' . $post->ID );
    }
}

// 5.3 — Сохранение метаданных
function usm_notes_save_due_date( $post_id ) {
    // Проверка nonce
    if ( ! isset( $_POST['usm_due_date_nonce'] ) ||
         ! wp_verify_nonce( $_POST['usm_due_date_nonce'], 'usm_save_due_date' ) ) {
        return;
    }

    // Не сохраняем при автосохранении
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }

    // Проверка прав
    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }

    if ( isset( $_POST['usm_due_date'] ) ) {
        $due_date = sanitize_text_field( $_POST['usm_due_date'] );
        $today    = date( 'Y-m-d' );

        // Поле обязательно
        if ( empty( $due_date ) ) {
            set_transient( 'usm_due_date_error_' . $post_id, 'Поле "Дата напоминания" обязательно для заполнения.', 45 );
            return;
        }

        // Валидация: дата не в прошлом
        if ( $due_date < $today ) {
            set_transient( 'usm_due_date_error_' . $post_id, 'Дата напоминания не может быть в прошлом.', 45 );
            return;
        }

        update_post_meta( $post_id, '_usm_due_date', $due_date );
    }
}
add_action( 'save_post', 'usm_notes_save_due_date' );

// =============================================
// ШАГ 5 (бонус): Колонка Due Date в списке заметок
// =============================================
function usm_notes_add_columns( $columns ) {
    $columns['usm_due_date'] = 'Дата напоминания';
    return $columns;
}
add_filter( 'manage_usm_note_posts_columns', 'usm_notes_add_columns' );

function usm_notes_render_column( $column, $post_id ) {
    if ( $column === 'usm_due_date' ) {
        $date = get_post_meta( $post_id, '_usm_due_date', true );
        echo $date ? esc_html( $date ) : '—';
    }
}
add_action( 'manage_usm_note_posts_custom_column', 'usm_notes_render_column', 10, 2 );

// =============================================
// ШАГ 6: Шорткод [usm_notes]
// =============================================

// 6.1 — Стили для фронтенда
function usm_notes_enqueue_styles() {
    wp_add_inline_style( 'wp-block-library', '
        .usm-notes-list {
            list-style: none;
            padding: 0;
            margin: 20px 0;
        }
        .usm-notes-list li {
            background: #f9f9f9;
            border: 1px solid #e0e0e0;
            border-radius: 6px;
            padding: 14px 18px;
            margin-bottom: 12px;
        }
        .usm-notes-list li h3 {
            margin: 0 0 6px;
            font-size: 1.1em;
        }
        .usm-notes-list li .usm-meta {
            font-size: 0.85em;
            color: #666;
        }
        .usm-notes-list li .usm-priority {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 3px;
            font-size: 0.8em;
            font-weight: 600;
            margin-right: 8px;
            text-transform: uppercase;
        }
        .usm-priority-high   { background: #fdecea; color: #b71c1c; }
        .usm-priority-medium { background: #fff8e1; color: #e65100; }
        .usm-priority-low    { background: #e8f5e9; color: #2e7d32; }
        .usm-notes-empty {
            color: #888;
            font-style: italic;
            padding: 16px 0;
        }
    ' );
}
add_action( 'wp_enqueue_scripts', 'usm_notes_enqueue_styles' );

// 6.2 — Обработчик шорткода
function usm_notes_shortcode( $atts ) {
    $atts = shortcode_atts( array(
        'priority'    => '',
        'before_date' => '',
    ), $atts, 'usm_notes' );

    $args = array(
        'post_type'      => 'usm_note',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'meta_value',
        'meta_key'       => '_usm_due_date',
        'order'          => 'ASC',
    );

    // Фильтр по приоритету
    if ( ! empty( $atts['priority'] ) ) {
        $args['tax_query'] = array(
            array(
                'taxonomy' => 'usm_priority',
                'field'    => 'slug',
                'terms'    => sanitize_text_field( $atts['priority'] ),
            ),
        );
    }

    // Фильтр по дате
    if ( ! empty( $atts['before_date'] ) ) {
        $args['meta_query'] = array(
            array(
                'key'     => '_usm_due_date',
                'value'   => sanitize_text_field( $atts['before_date'] ),
                'compare' => '<=',
                'type'    => 'DATE',
            ),
        );
    }

    $query = new WP_Query( $args );

    if ( ! $query->have_posts() ) {
        return '<p class="usm-notes-empty">Нет заметок с указанными параметрами.</p>';
    }

    $output = '<ul class="usm-notes-list">';

    while ( $query->have_posts() ) {
        $query->the_post();
        $due_date  = get_post_meta( get_the_ID(), '_usm_due_date', true );
        $terms     = get_the_terms( get_the_ID(), 'usm_priority' );
        $priority_name = '';
        $priority_slug = '';

        if ( $terms && ! is_wp_error( $terms ) ) {
            $priority_name = esc_html( $terms[0]->name );
            $priority_slug = esc_attr( $terms[0]->slug );
        }

        $output .= '<li>';
        $output .= '<h3>' . esc_html( get_the_title() ) . '</h3>';
        $output .= '<div class="usm-meta">';

        if ( $priority_name ) {
            $output .= '<span class="usm-priority usm-priority-' . $priority_slug . '">'
                     . $priority_name . '</span>';
        }

        if ( $due_date ) {
            $output .= '<span>📅 Due: ' . esc_html( $due_date ) . '</span>';
        }

        $output .= '</div>';
        $output .= '</li>';
    }

    $output .= '</ul>';
    wp_reset_postdata();

    return $output;
}
add_shortcode( 'usm_notes', 'usm_notes_shortcode' );
