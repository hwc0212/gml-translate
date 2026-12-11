<?php
/** Native administrator workflow; no JavaScript or background task is added. */
if ( ! defined( 'ABSPATH' ) ) exit;
final class GML_Manual_Publish_Admin {
    public function request( array $post ) {
        if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'forbidden', __( 'Permission denied.', 'gml-translate' ) );
        if ( ! is_string( $_REQUEST['gml_manual_nonce'] ?? null ) ) return new WP_Error( 'nonce', __( 'Invalid request token.', 'gml-translate' ) );
        check_admin_referer( 'gml_manual_publish', 'gml_manual_nonce' );
        $action = is_string( $post['manual_action'] ?? null ) ? sanitize_key( $post['manual_action'] ) : '';
        $translations = isset( $post['manual_text'] ) && is_array( $post['manual_text'] ) ? wp_unslash( $post['manual_text'] ) : [];
        $expected = is_string( $post['manual_snapshot'] ?? null ) ? wp_unslash( $post['manual_snapshot'] ) : '';
        if ( $action === 'fill' || $action === 'finish' ) {
            if ( ( $post['manual_confirmation'] ?? '' ) !== '1' ) return new WP_Error( 'confirmation', __( 'Confirm the shared impact and cache effects.', 'gml-translate' ) );
            if ( $action === 'finish' ) {
                if ( ( $post['finish_word'] ?? '' ) !== 'FINISH' ) return new WP_Error( 'confirmation', __( 'Type FINISH to review safe removal of protection.', 'gml-translate' ) );
                return GML_Manual_Publish::finish( $expected );
            }
            return GML_Manual_Publish::fill( $translations, $expected );
        }
        $keys = is_string( $post['manual_resources'] ?? null ) ? preg_split( '/\s+/', trim( wp_unslash( $post['manual_resources'] ) ) ) : [];
        $source = is_string( $post['manual_source'] ?? null ) ? wp_unslash( $post['manual_source'] ) : '';
        $context = is_string( $post['manual_context'] ?? 'text' ) ? sanitize_key( $post['manual_context'] ?? 'text' ) : '';
        $scope = is_string( $post['manual_scope'] ?? 'new_assets' ) ? sanitize_key( $post['manual_scope'] ?? 'new_assets' ) : '';
        if ( $action === 'preview' ) return GML_Manual_Publish::preview( $keys, $source, $translations, $context, $scope );
        if ( $action === 'prepare' && ( $post['manual_confirmation'] ?? '' ) === '1' ) return GML_Manual_Publish::prepare( $keys, $source, $translations, $context, $expected, $scope );
        return new WP_Error( 'confirmation', __( 'Preview and confirm the exact source, manual texts and shared impact first.', 'gml-translate' ) );
    }

    /** Keep rejected input copyable without applying it to a changed guard or tuple. */
    private function recovery_copy( array $post ) {
        if ( ! in_array( $post['manual_action'] ?? '', [ 'preview', 'prepare', 'fill' ], true ) || ! is_array( $post['manual_text'] ?? null ) ) return;
        $values = array_filter( wp_unslash( $post['manual_text'] ), static function( $value ) { return is_string( $value ) && trim( $value ) !== ''; } );
        if ( ! $values ) return;
        echo '<details class="gml-manual-unsaved" open><summary>' . esc_html__( 'Submitted translations — recovery copy', 'gml-translate' ) . '</summary><p>' . esc_html__( 'Check the current stored translations below. These submitted values are copy-only and are not filled into or submitted with the new confirmation.', 'gml-translate' ) . '</p>';
        foreach ( array_slice( $values, 0, 12, true ) as $language => $text ) {
            $limit = GML_Manual_Publish::MAX_TEXT_BYTES * 4;
            $copy = function_exists( 'mb_strcut' ) ? mb_strcut( $text, 0, $limit, 'UTF-8' ) : substr( $text, 0, $limit );
            echo '<p><label>' . esc_html( (string) $language ) . '<textarea class="large-text" rows="3" readonly>' . esc_textarea( $copy ) . '</textarea></label></p>';
            if ( strlen( $text ) > $limit ) echo '<p>' . esc_html__( 'This oversized recovery display is truncated. The original form input limit still applies.', 'gml-translate' ) . '</p>';
        }
        echo '</details>';
    }

    private function start( $action, $token = '' ) {
        echo '<form method="post">'; wp_nonce_field( 'gml_manual_publish', 'gml_manual_nonce' );
        echo '<input type="hidden" name="manual_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="manual_snapshot" value="' . esc_attr( $token ) . '">';
    }
    private function confirmation() {
        echo '<p><label><input type="checkbox" name="manual_confirmation" value="1" required> ' . esc_html__( 'I accept the displayed protection scope and reviewed shared write references, existing translations and cache effects. New references can share these assets; stored translations will not be replaced.', 'gml-translate' ) . '</label></p>';
    }
    private function scope_notice( array $state ) {
        if ( GML_Manual_Publish::scope( $state ) === 'new_assets' ) echo '<p><strong>' . esc_html__( 'Scope: declared text and newly observed assets, in every configured language.', 'gml-translate' ) . '</strong> ' . esc_html__( 'Existing baseline text continues normal AI processing. Known new assets remain protected if removed from a later render. Protection has no automatic expiry.', 'gml-translate' ) . '</p>';
        else echo '<p><strong>' . esc_html__( 'Scope: full selected pages, including old shared assets.', 'gml-translate' ) . '</strong> ' . esc_html__( 'This can affect old shared text on other resources. Existing full-page protection is kept; no upgrade silently narrows it.', 'gml-translate' ) . '</p>';
    }
    private function impact( array $snapshot ) {
        $this->scope_notice( $snapshot['state'] );
        echo '<p>' . esc_html( sprintf( __( '%1$d selected resources; %2$d protected source identities; %3$d stored references of the declared text.', 'gml-translate' ), count( $snapshot['state']['keys'] ), count( GML_Manual_Publish::protected_hashes( $snapshot['state'] ) ), count( $snapshot['references'] ) ) ) . '</p>';
        if ( $snapshot['references_truncated'] ) echo '<p>' . esc_html__( 'The declared text has at least 1001 shared resources. The list below is limited; new manual writes remain blocked by the review limit. Existing protection is active and may be finished only after all current required translations are stored.', 'gml-translate' ) . '</p>';
        echo '<details><summary>' . esc_html__( 'View declared-text shared write references', 'gml-translate' ) . '</summary><ul>';
        foreach ( $snapshot['references'] as $ref ) echo '<li><code>' . esc_html( $ref['resource_key'] ) . '</code> — ' . esc_html( $ref['discovery_state'] ) . '</li>';
        echo '</ul></details><p>' . esc_html__( 'Other protected identities can be shared by more resources; this is not a list or count of all affected URLs. Manual writes retain the existing readiness/review and cache invalidation mechanisms. They do not force indexability or confirm public cache freshness.', 'gml-translate' ) . '</p>';
    }
    private function gaps( array $snapshot ) {
        $counts = []; foreach ( $snapshot['remaining'] as $gap ) $counts[$gap['target_lang']] = ( $counts[$gap['target_lang']] ?? 0 ) + 1;
        echo '<p class="gml-manual-gaps"><strong>' . esc_html__( 'Current live / queued missing translations:', 'gml-translate' ) . '</strong> ';
        if ( ! $counts ) echo esc_html__( 'None at this snapshot. Unused declared text can be cancelled safely.', 'gml-translate' );
        foreach ( $counts as $lang => $count ) echo esc_html( $lang . ': ' . $count ) . ' ';
        echo '</p>';
        if ( $counts ) {
            echo '<details><summary>' . esc_html__( 'View missing identities (first 20)', 'gml-translate' ) . '</summary><ul>';
            foreach ( array_slice( $snapshot['remaining'], 0, 20 ) as $gap ) echo '<li>' . esc_html( $gap['source_lang'] . ' → ' . $gap['target_lang'] . ' / ' . $gap['origin'] ) . ' — <code>' . esc_html( $gap['source_hash'] ) . '</code></li>';
            echo '</ul></details><p>' . esc_html__( 'Hashes identify assets; do not translate them. Use the existing inventory manual editor for extra new strings. Missing languages are not filled automatically. Completing only English/French does not finish a live four-language preparation.', 'gml-translate' ) . '</p>';
        }
    }
    private function translation_fields( array $snapshot, $restore = [] ) {
        echo '<table class="widefat"><thead><tr><th>' . esc_html__( 'Language', 'gml-translate' ) . '</th><th>' . esc_html__( 'Manual text (blank keeps it missing)', 'gml-translate' ) . '</th></tr></thead><tbody>';
        foreach ( $snapshot['languages'] as $lang ) {
            $existing = null;
            foreach ( $snapshot['tm'] as $row ) if ( $row['source_hash'] === $snapshot['state']['source_hash'] && $row['source_lang'] === $snapshot['source_lang'] && $row['target_lang'] === $lang ) $existing = $row;
            echo '<tr><td>' . esc_html( $lang ) . '</td><td>';
            if ( $existing ) echo '<p>' . esc_html( $existing['status'] ) . '</p><pre style="white-space:pre-wrap">' . esc_html( $existing['translated_text'] ) . '</pre><p>' . esc_html__( 'Kept unchanged. Use the normal translation editor to deliberately edit an existing row.', 'gml-translate' ) . '</p>';
            else echo '<textarea name="manual_text[' . esc_attr( $lang ) . ']" class="large-text" rows="3" maxlength="8192">' . esc_textarea( $restore[$lang] ?? '' ) . '</textarea>';
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }
    public function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        echo '<h2>' . esc_html__( 'Prepare manual translations and protect local AI work', 'gml-translate' ) . '</h2><p>' . esc_html__( 'Global AI stays enabled. Choose the protection scope before confirming. The declared text is protected in every language, including existing queued/retry work. This screen does not publish source content or automatically translate other languages.', 'gml-translate' ) . '</p>';
        $preview = null; $shown_error = '';
        if ( isset( $_POST['manual_action'] ) ) {
            $result = $this->request( $_POST );
            if ( is_wp_error( $result ) ) { $shown_error = $result->get_error_code(); echo '<div class="notice notice-error"><p><code>' . esc_html( $shown_error ) . '</code>: ' . esc_html( $result->get_error_message() ) . '</p></div>'; $this->recovery_copy( $_POST ); }
            elseif ( ( $_POST['manual_action'] ?? '' ) === 'preview' ) $preview = $result;
            else echo '<div class="notice notice-success"><p>' . esc_html__( 'Confirmed. No AI was started or retried; existing manual and automatic text was kept. Review current protection and readiness below.', 'gml-translate' ) . '</p></div>';
        }
        $review = GML_Manual_Publish::review();
        if ( is_wp_error( $review ) ) {
            $active = GML_Manual_Publish::state();
            if ( is_array( $active ) ) { echo '<h3>' . esc_html__( 'Protection active', 'gml-translate' ) . '</h3>'; $this->scope_notice( $active ); echo '<p>' . esc_html__( 'Protection details could not be read. Protection was not removed; no unsafe save or force finish is offered.', 'gml-translate' ) . '</p>'; }
            if ( $shown_error !== $review->get_error_code() ) echo '<div class="notice notice-error"><p><code>' . esc_html( $review->get_error_code() ) . '</code>: ' . esc_html( $review->get_error_message() ) . '</p></div>';
            return;
        }
        if ( $review ) {
            echo '<h3>' . esc_html__( 'Protection active', 'gml-translate' ) . '</h3><p><code>' . esc_html( implode( ', ', $review['state']['keys'] ) ) . '</code></p><pre style="white-space:pre-wrap">' . esc_html( $review['state']['source'] ) . '</pre>';
            $this->impact( $review ); $this->gaps( $review );
            $this->start( 'fill', $review['token'] ); $this->translation_fields( $review ); $this->confirmation();
            submit_button( __( 'Save missing manual translations', 'gml-translate' ) ); echo '</form>';
            $this->start( 'finish', $review['token'] );
            echo '<h3>' . esc_html__( 'Finish or cancel safely', 'gml-translate' ) . '</h3><p>' . esc_html__( 'Protection can end only when current inventories are valid and every live or queued protected tuple has a stored translation. Unused unqueued prepared text may be left in the library. No queue is resumed, retried or prioritized. After finishing, future source edits follow normal AI rules.', 'gml-translate' ) . '</p><label>' . esc_html__( 'Type FINISH', 'gml-translate' ) . ' <input name="finish_word" pattern="FINISH" required autocomplete="off"></label>';
            $this->confirmation(); submit_button( __( 'Check completeness and finish protection', 'gml-translate' ), 'secondary' ); echo '</form>'; return;
        }
        $values = is_array( $_POST['manual_text'] ?? null ) ? wp_unslash( $_POST['manual_text'] ) : [];
        $values = array_filter( $values, 'is_string' );
        if ( $preview ) {
            $this->impact( $preview ); $this->start( 'prepare', $preview['token'] );
            echo '<input type="hidden" name="manual_resources" value="' . esc_attr( implode( "\n", $preview['state']['keys'] ) ) . '"><textarea hidden name="manual_source">' . esc_textarea( $preview['state']['source'] ) . '</textarea><input type="hidden" name="manual_context" value="' . esc_attr( $preview['state']['context'] ) . '"><input type="hidden" name="manual_scope" value="' . esc_attr( GML_Manual_Publish::scope( $preview['state'] ) ) . '">';
            foreach ( $values as $lang => $text ) if ( is_string( $text ) ) echo '<textarea hidden name="manual_text[' . esc_attr( $lang ) . ']">' . esc_textarea( $text ) . '</textarea>';
            echo '<pre style="white-space:pre-wrap">' . esc_html( $preview['state']['source'] ) . '</pre>';
            foreach ( $preview['records'] as $row ) echo '<p><strong>' . esc_html( $row['target_lang'] ) . '</strong>: ' . esc_html( $row['translated_text'] ) . '</p>';
            $this->confirmation(); submit_button( __( 'Prepare manual text and activate protection', 'gml-translate' ) ); echo '</form>'; return;
        }
        $this->start( 'preview' );
        echo '<p><label>' . esc_html__( 'Published resource keys, one per line (maximum 10)', 'gml-translate' ) . '<textarea name="manual_resources" class="large-text" rows="3" required>' . esc_textarea( is_string( $_POST['manual_resources'] ?? null ) ? wp_unslash( $_POST['manual_resources'] ) : '' ) . '</textarea></label></p><p><label>' . esc_html__( 'Exact new source text (plain text, maximum 8192 bytes)', 'gml-translate' ) . '<textarea name="manual_source" class="large-text" rows="4" required maxlength="8192">' . esc_textarea( is_string( $_POST['manual_source'] ?? null ) ? wp_unslash( $_POST['manual_source'] ) : '' ) . '</textarea></label></p><p><label>' . esc_html__( 'Context', 'gml-translate' ) . ' <select name="manual_context">';
        $selected_context = is_string( $_POST['manual_context'] ?? null ) ? sanitize_key( $_POST['manual_context'] ) : 'text';
        foreach ( [ 'text', 'attribute', 'seo_title', 'seo_meta' ] as $context ) echo '<option value="' . esc_attr( $context ) . '" ' . selected( $selected_context, $context, false ) . '>' . esc_html( $context ) . '</option>';
        echo '</select></label></p>';
        // Reuse configured local language options without writing any settings.
        foreach ( GML_Language_Utils::enabled_local_target_codes() as $lang ) echo '<p><label>' . esc_html( $lang ) . '<textarea name="manual_text[' . esc_attr( $lang ) . ']" class="large-text" rows="3" maxlength="8192">' . esc_textarea( $values[$lang] ?? '' ) . '</textarea></label></p>';
        echo '<p><label>' . esc_html__( 'Protection scope', 'gml-translate' ) . ' <select name="manual_scope">';
        $scope = is_string( $_POST['manual_scope'] ?? null ) ? sanitize_key( $_POST['manual_scope'] ) : 'new_assets';
        foreach ( [ 'new_assets' => __( 'Declared text and new assets (existing text follows normal AI rules)', 'gml-translate' ), 'full_page' => __( 'Full selected pages (includes old shared assets)', 'gml-translate' ) ] as $value => $label ) echo '<option value="' . esc_attr( $value ) . '" ' . selected( $scope, $value, false ) . '>' . esc_html( $label ) . '</option>';
        echo '</select></label></p>';
        submit_button( __( 'Preview source, translations and shared impact', 'gml-translate' ), 'secondary' ); echo '</form>';
    }
}
