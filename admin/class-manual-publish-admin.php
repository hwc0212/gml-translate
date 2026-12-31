<?php
/** Native administrator workflow; no JavaScript or background task is added. */
if ( ! defined( 'ABSPATH' ) ) exit;
final class GML_Manual_Publish_Admin {
    private $batch = '';
    private $creating = false;

    public function request( array $post ) {
        if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'forbidden', __( 'Permission denied.', 'gml-translate' ) );
        if ( ! is_string( $_REQUEST['gml_manual_nonce'] ?? null ) ) return new WP_Error( 'nonce', __( 'Invalid request token.', 'gml-translate' ) );
        check_admin_referer( 'gml_manual_publish', 'gml_manual_nonce' );
        $action = is_string( $post['manual_action'] ?? null ) ? sanitize_key( $post['manual_action'] ) : '';
        $translations = isset( $post['manual_text'] ) && is_array( $post['manual_text'] ) ? wp_unslash( $post['manual_text'] ) : [];
        $expected = is_string( $post['manual_snapshot'] ?? null ) ? wp_unslash( $post['manual_snapshot'] ) : '';
        if ( in_array( $action, [ 'hold_preview', 'hold_confirm' ], true ) ) {
            $id = $post['manual_batch'] ?? '';
            if ( ! is_string( $id ) || $id === '' || ( $this->batch !== '' && $this->batch !== $id ) || $this->creating ) return new WP_Error( 'batch', __( 'Select this protection first.', 'gml-translate' ) );
            if ( $action === 'hold_preview' ) return GML_Manual_Holds::preview( $id );
            return GML_Manual_Holds::confirm( $id, [
                'token'=>$expected, 'action'=>$post['hold_word'] ?? '', 'queue'=>$post['hold_queue'] ?? '', 'shared'=>$post['hold_shared'] ?? '',
            ] );
        }
        if ( in_array( $action, [ 'resource_preview', 'resource_prepare' ], true ) ) {
            $keys = is_string( $post['manual_resources'] ?? null ) ? preg_split( '/\s+/', trim( wp_unslash( $post['manual_resources'] ) ) ) : [];
            $keys = array_values( array_filter( $keys ) ); $plans = [];
            if ( ( $post['resource_name'] ?? '' ) !== '' || ( $post['resource_slug'] ?? '' ) !== '' || ( $post['resource_description'] ?? '' ) !== '' ) {
                $plan = []; foreach ( [ 'taxonomy', 'slug', 'name', 'description' ] as $field ) {
                    if ( ! is_string( $post['resource_' . $field] ?? null ) ) return new WP_Error( 'input', __( 'Use plain category plan fields.', 'gml-translate' ) );
                    $plan[$field] = wp_unslash( $post['resource_' . $field] );
                }
                $plans[] = $plan;
            }
            if ( $action === 'resource_preview' ) return GML_Manual_Publish::preview_resources( $keys, $plans );
            if ( ( $post['manual_confirmation'] ?? '' ) !== '1' ) return new WP_Error( 'confirmation', __( 'Confirm the reviewed resource scope first.', 'gml-translate' ) );
            return GML_Manual_Publish::prepare_resources( $keys, $plans, $expected );
        }
        if ( $action === 'fill' || $action === 'finish' ) {
            $batch = $post['manual_batch'] ?? '';
            if ( ! is_string( $batch ) || ( $this->batch !== '' && $this->batch !== $batch ) || $this->creating ) return new WP_Error( 'batch', __( 'Review the selected batch first.', 'gml-translate' ) );
            if ( ( $post['manual_confirmation'] ?? '' ) !== '1' ) return new WP_Error( 'confirmation', __( 'Confirm the shared impact and cache effects.', 'gml-translate' ) );
            if ( $action === 'finish' ) {
                if ( ( $post['finish_word'] ?? '' ) !== 'FINISH' ) return new WP_Error( 'confirmation', __( 'Type FINISH to review safe removal of protection.', 'gml-translate' ) );
                return GML_Manual_Publish::finish( $expected, $batch );
            }
            return GML_Manual_Publish::fill( $translations, $expected, $batch );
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
        echo '<form method="post" action="' . esc_url( $this->batch !== '' ? $this->remaining_url() : '' ) . '">'; wp_nonce_field( 'gml_manual_publish', 'gml_manual_nonce' );
        if ( $action === 'finish' || $action === 'fill' ) echo '<input type="hidden" name="manual_batch" value="' . esc_attr( $this->batch ) . '">';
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
    private function remaining_url( $page = 0 ) {
        $args = [ 'page' => 'gml-translate', 'tab' => 'manual', 'manual_mode' => 'resources' ];
        if ( $this->batch !== '' ) $args['manual_batch'] = $this->batch;
        if ( $page ) $args['manual_remaining'] = $page;
        return add_query_arg( $args, admin_url( 'admin.php' ) );
    }

    private function evidence_code( $value ) {
        if ( $value === null || $value === '' ) return __( 'missing', 'gml-translate' );
        return preg_match( '/^[a-z0-9_.:-]{1,64}$/iD', $value ) ? $value : __( 'withheld', 'gml-translate' );
    }

    /** Dedicated GET view. Do not render the guard token, write controls or recovery form. */
    private function render_remaining() {
        echo '<h2>' . esc_html__( 'Remaining protected translations (read only)', 'gml-translate' ) . '</h2>';
        echo '<p><a href="' . esc_url( $this->remaining_url() ) . '">' . esc_html__( 'Back to Manual Publishing', 'gml-translate' ) . '</a></p>';
        $raw = $_GET['manual_remaining'];
        if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'GET' || $_POST || ! is_string( $raw ) || ! preg_match( '/^[1-9][0-9]{0,3}$/D', $raw ) ) {
            echo '<p>' . esc_html__( 'Use the read-only link from the active resource batch.', 'gml-translate' ) . '</p>';
            return;
        }
        $data = GML_Manual_Resource_Publish::inspect_remaining( (int) $raw, $this->batch );
        if ( is_wp_error( $data ) ) {
            echo '<p role="alert">' . esc_html( $data->get_error_message() ) . '</p>';
            return;
        }
        $counts = [];
        foreach ( $data['counts'] as $lang => $count ) $counts[] = $lang . ' ' . $count;
        echo '<p><strong>' . esc_html( sprintf( __( '%d remaining', 'gml-translate' ), $data['total'] ) ) . '</strong> ' . esc_html( implode( ' · ', $counts ) ) . '</p>';
        echo '<p>' . esc_html__( 'Current local configuration', 'gml-translate' ) . ' <code>' . esc_html( $data['source_lang'] . ' → ' . implode( ', ', $data['languages'] ) ) . '</code></p>';
        echo '<p>' . esc_html__( 'Live means a matching manifest generation anywhere on this site, including shared or stale resources. It does not confirm public visibility. Queued includes pending, processing and failed records even outside current languages. Both origins can apply to one tuple. History alone does not block.', 'gml-translate' ) . '</p>';
        echo '<p>' . esc_html__( 'Each page is a fresh snapshot. Up to 20 tuples per page, 20 references per source and 240 characters per verified preview. Unavailable means no verified text within the inspected records. This view does not certify that protection can end.', 'gml-translate' ) . '</p>';
        if ( ! $data['items'] ) return;
        echo '<table class="widefat striped"><thead><tr>';
        foreach ( [ __( 'Hash | source | target', 'gml-translate' ), __( 'Source and references', 'gml-translate' ), __( 'Translation memory and queue', 'gml-translate' ) ] as $title ) echo '<th>' . esc_html( $title ) . '</th>';
        echo '</tr></thead><tbody>';
        foreach ( $data['items'] as $key => $row ) {
            $shared = $data['shared'][explode( '|', $key )[0]];
            $source = $shared['source'];
            echo '<tr><td><code style="overflow-wrap:anywhere">' . esc_html( $key ) . '</code><p>' . esc_html( implode( ' + ', $row['origins'] ) ) . '</p>';
            echo esc_html( $row['target_current'] ? __( 'Current target', 'gml-translate' ) : __( 'Non-current target', 'gml-translate' ) );
            if ( ! $row['source_current'] ) echo '<br>' . esc_html__( 'Non-current source', 'gml-translate' );
            if ( ! $row['target_current'] || ! $row['source_current'] ) {
                echo '<p>' . esc_html__( 'Blocked by queued work outside the current language pair. Changing languages can make old tasks runnable again.', 'gml-translate' ) . '</p>';
            }
            if ( ! empty( $row['batch_member'] ) ) {
                echo '<p>' . esc_html__( 'Matches inventory in this batch, including dynamic content.', 'gml-translate' ) . '</p>';
                if ( ! $row['registered'] ) echo '<p>' . esc_html__( 'Protected by inventory membership only. The saved identity list did not include this source.', 'gml-translate' ) . '</p>';
            } elseif ( isset( $row['batch_member'] ) && in_array( 'live', $row['origins'], true ) ) {
                echo '<p>' . esc_html__( 'Live reference outside the matching batch scope. This retained source is still protected across the site.', 'gml-translate' ) . '</p>';
            }
            if ( $source['state'] === 'unavailable' ) echo '<p>' . esc_html__( 'The source could not be verified. Do not translate the identifier or assume the reference is obsolete.', 'gml-translate' ) . '</p>';
            echo '</td><td><strong>' . esc_html( trim( $source['state'] . ' ' . $source['from'] ) ) . '</strong>';
            if ( $source['text'] !== '' ) echo '<p style="white-space:pre-wrap;overflow-wrap:anywhere">' . esc_html( $source['text'] ) . '</p>';
            if ( $shared['refs'] ) {
                echo '<details><summary>' . esc_html( $shared['truncated'] ? __( 'References truncated (first 20)', 'gml-translate' ) : sprintf( __( 'All %d references', 'gml-translate' ), count( $shared['refs'] ) ) ) . '</summary><ul>';
                foreach ( $shared['refs'] as $ref ) {
                    echo '<li>' . esc_html( '#' . $ref['id'] . ' ' . $this->evidence_code( $ref['resource_key'] ) . ' · g' . $ref['manifest_generation'] . ' · ' . $this->evidence_code( $ref['discovery_state'] ) . ' · ' . $this->evidence_code( $ref['context_type'] ) ) . '</li>';
                }
                echo '</ul></details>';
            } else echo '<p>' . esc_html__( 'No matching manifest references', 'gml-translate' ) . '</p>';
            echo '</td><td>';
            if ( ! $row['tm'] ) echo '<p>' . esc_html__( 'TM missing', 'gml-translate' ) . '</p>';
            foreach ( $row['tm'] as $tm ) {
                echo '<p>' . esc_html( 'TM #' . $tm['id'] . ' ' . $tm['status'] . ' · ' . ( $tm['nonempty'] ? __( 'non-empty', 'gml-translate' ) : __( 'empty', 'gml-translate' ) ) ) . '</p>';
            }
            if ( ! $row['queue'] ) echo '<p>' . esc_html__( 'No queue row', 'gml-translate' ) . '</p>';
            foreach ( $row['queue'] as $q ) {
                $scope = $q['blocking'] ? __( 'blocking', 'gml-translate' ) : __( 'history only', 'gml-translate' );
                echo '<p>' . esc_html( sprintf( __( 'Queue #%1$d · %2$s (%3$s) · context %4$s · priority %5$s · attempts %6$s', 'gml-translate' ),
                    $q['id'], $q['status'], $scope, $this->evidence_code( $q['context'] ), $this->evidence_code( $q['priority'] ), $this->evidence_code( $q['attempts'] ) ) ) . '</p>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table><p>' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'gml-translate' ), $data['page'], $data['pages'] ) );
        foreach ( [ -1 => __( 'Previous', 'gml-translate' ), 1 => __( 'Next', 'gml-translate' ) ] as $offset => $label ) {
            $page = $data['page'] + $offset;
            if ( $page >= 1 && $page <= $data['pages'] ) echo ' <a href="' . esc_url( $this->remaining_url( $page ) ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</p>';
    }

    /** List only registered scope here. Fetch current inventory for the selected batch. */
    private function batch_list( array $list, $base, $reserved = 0 ) {
        echo '<div class="gml-batches"><div class="gml-batches-header"><h2>' . esc_html__( 'Active protection batches', 'gml-translate' ) . ' (' . count( $list ) . '/' . ( GML_Manual_Publish::MAX_BATCHES - $reserved ) . ')</h2>';
        if ( count( $list ) + $reserved < GML_Manual_Publish::MAX_BATCHES && ! $this->creating ) {
            echo '<a class="button button-primary" href="' . esc_url( add_query_arg( 'manual_batch', 'new', $base ) ) . '">' . esc_html__( 'New independent resource batch', 'gml-translate' ) . '</a>';
        }
        echo '</div><p>' . esc_html__( 'Review and finish one batch at a time. Shared sources stay protected while any batch covers them.', 'gml-translate' ) . '</p>';
        echo '<table class="widefat striped"><thead><tr>';
        foreach ( [ __( 'Protected resources', 'gml-translate' ), __( 'Scope', 'gml-translate' ), __( 'Languages', 'gml-translate' ), __( 'Batch', 'gml-translate' ) ] as $label ) {
            echo '<th scope="col">' . esc_html( $label ) . '</th>';
        }
        echo '</tr></thead><tbody>';
        $products = false;
        foreach ( $list as $id => $one ) {
            $labels = $one['keys'] ?? [];
            $scopes = [];
            foreach ( $one['entries'] ?? [] as $e ) {
                $labels[] = $e['kind'] === 'post' ? 'post:' . $e['post_type'] . ':' . $e['id'] : 'term:' . $e['taxonomy'] . ':' . ( $e['id'] ?: $e['slug'] );
                $scopes[$e['scope']] = $e['scope'] === 'new_assets' ? __( 'New assets only', 'gml-translate' ) : __( 'First publication', 'gml-translate' );
                if ( ( $e['post_type'] ?? '' ) === 'product' ) $products = true;
            }
            if ( ! $scopes ) $scopes[] = __( 'Manual text preparation', 'gml-translate' );
            $selected = $this->batch === $id || ( count( $list ) === 1 && ! $this->creating && $this->batch === '' );
            echo '<tr' . ( $selected ? ' class="gml-selected-batch"' : '' ) . '><td>';
            foreach ( $labels as $label ) echo '<code>' . esc_html( $label ) . '</code> ';
            echo '</td><td>' . esc_html( implode( ' / ', $scopes ) ) . '</td><td>' . esc_html( strtoupper( implode( ' · ', $one['languages'] ) ) ) . '</td>';
            echo '<td><a class="button" href="' . esc_url( add_query_arg( 'manual_batch', $id, $base ) ) . '">' .
                esc_html( $selected ? __( 'Selected', 'gml-translate' ) : __( 'Review batch', 'gml-translate' ) ) . '</a></td></tr>';
        }
        echo '</tbody></table>';
        if ( count( $list ) > 1 || $products ) {
            echo '<p class="description">' . esc_html__( 'Before reverting to local.21, finish all added batches and verify that only the original protection remains.', 'gml-translate' ) . '</p>';
        }
        echo '</div>';
    }

    private function hold_form( $id, $restore ) {
        $this->start( 'hold_preview' );
        echo '<input type="hidden" name="manual_batch" value="' . esc_attr( $id ) . '">';
        submit_button( $restore ? __( 'Review restoration', 'gml-translate' ) : __( 'Review independent protection', 'gml-translate' ), 'secondary', 'submit', false );
        echo '</form>';
    }

    private function hold_list( $held ) {
        echo '<div class="card" style="max-width:980px;border-left:4px solid #2271b1"><h2>' . esc_html__( 'Independent protection', 'gml-translate' ) . '</h2>';
        echo '<p>' . esc_html__( 'Only the listed queue pairs and shared identities remain on hold. Other work follows normal rules. No automatic expiry.', 'gml-translate' ) . '</p>';
        foreach ( $held as $id => $batch ) {
            $hold = $batch['independent'];
            echo '<hr><p><strong>' . esc_html( sprintf( __( '%1$d archived tasks · %2$d shared sources', 'gml-translate' ), count( $hold['rows'] ), count( $hold['shared'] ) ) ) . '</strong> &nbsp; ' . esc_html( gmdate( 'Y-m-d H:i', $hold['at'] ) . ' UTC' ) . '</p>';
            echo '<p>' . esc_html__( 'Reserved for rollback', 'gml-translate' ) . ' ';
            foreach ( $batch['entries'] as $e ) echo '<code>' . esc_html( ( $e['post_type'] ?? $e['taxonomy'] ) . ' #' . $e['id'] ) . '</code> ';
            echo '</p><details><summary>' . esc_html__( 'Held identities and original language pairs', 'gml-translate' ) . '</summary><ul>';
            foreach ( $hold['rows'] as $qid => $row ) echo '<li>' . esc_html( '#' . $qid . ' · ' . $row['from'] . ' → ' . $row['to'] . ' · ' . $row['hash'] ) . '</li>';
            foreach ( $hold['shared'] as $hash => $refs ) echo '<li>' . esc_html( sprintf( __( '%1$s · all languages · %2$d references at transfer', 'gml-translate' ), $hash, $refs ) ) . '</li>';
            echo '</ul></details><p></p>';
            $this->hold_form( $id, true );
        }
        echo '<p class="description">' . esc_html__( 'Each hold reserves its original batch slot and resources. Restore all batches here before rolling back to local.28. The older reader applies full original protection and does not support archive controls.', 'gml-translate' ) . '</p></div>';
    }

    private function hold_review( $plan ) {
        $restore = $plan['action'] === 'RESTORE';
        echo '<section class="card gml-hold-review" style="max-width:960px;border-top:4px solid #2271b1"><h2>' . esc_html( $restore ? __( 'Restore original protection', 'gml-translate' ) : __( 'Transfer remaining risks', 'gml-translate' ) ) . '</h2>';
        echo '<p>' . esc_html( $restore ? __( 'Reapply the entire original batch. Tasks remain protected. Nothing will be translated, resumed or retried.', 'gml-translate' ) : __( 'Complete inventories checked. The original pages will return to normal processing. Only the risks below will stay protected. The original batch slot remains reserved for rollback.', 'gml-translate' ) ) . '</p>';
        $this->start( 'hold_confirm', $plan['token'] );
        echo '<input type="hidden" name="manual_batch" value="' . esc_attr( $plan['batch'] ) . '">';
        if ( $plan['rows'] ) {
            echo '<h3>' . esc_html__( 'Historical queue', 'gml-translate' ) . '</h3><table class="widefat striped"><thead><tr>';
            foreach ( [ __( 'Queue ID', 'gml-translate' ), __( 'Pair', 'gml-translate' ), __( 'Source', 'gml-translate' ), __( 'Stored status', 'gml-translate' ) ] as $head ) echo '<th>' . esc_html( $head ) . '</th>';
            echo '</tr></thead><tbody>';
            foreach ( $plan['rows'] as $id => $row ) {
                echo '<tr><td>#' . (int) $id . '</td><td>' . esc_html( $row['from'] . ' → ' . $row['to'] ) . '</td><td>' . esc_html( wp_html_excerpt( $plan['texts'][$id], 140, '…' ) ) . '</td><td>' . esc_html__( 'Pending · 0 attempts', 'gml-translate' ) . '</td></tr>';
            }
            echo '</tbody></table><p><label><input type="checkbox" required name="hold_queue" value="1"> ' . esc_html( $restore ? __( 'Restore these tasks under batch protection without scheduling them.', 'gml-translate' ) : __( 'Archive these inactive language pairs in place, even if the language is re-enabled.', 'gml-translate' ) ) . '</label></p>';
        }
        if ( $plan['shared'] ) {
            echo '<h3>' . esc_html__( 'Shared sources · all languages', 'gml-translate' ) . '</h3>';
            foreach ( $plan['shared'] as $hash => $n ) echo '<p><code>' . esc_html( $hash ) . '</code> ' . esc_html( sprintf( __( '%d external references at transfer · source unavailable', 'gml-translate' ), $n ) ) . '</p>';
            if ( $plan['refs'] ) echo '<details><summary>' . esc_html__( 'View external resources', 'gml-translate' ) . '</summary><p>' . esc_html( implode( ', ', $plan['refs'] ) ) . '</p></details>';
            echo '<p><label><input type="checkbox" required name="hold_shared" value="1"> ' . esc_html( $restore ? __( 'Return shared identities to the original batch.', 'gml-translate' ) : __( 'Protect these identifiers on current and future pages without guessing their text.', 'gml-translate' ) ) . '</label></p>';
        }
        echo '<p><label>' . esc_html( sprintf( __( 'Type %s to confirm', 'gml-translate' ), $plan['action'] ) ) . ' <input name="hold_word" required autocomplete="off" pattern="' . esc_attr( $plan['action'] ) . '"></label> ';
        submit_button( $restore ? __( 'Restore protected batch', 'gml-translate' ) : __( 'Transfer and close batch', 'gml-translate' ), 'primary', 'submit', false );
        echo ' <a href="' . esc_url( $this->remaining_url() ) . '">' . esc_html__( 'Cancel', 'gml-translate' ) . '</a></p></form></section>';
    }

    public function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $this->batch = $_GET['manual_batch'] ?? ( $_POST['manual_batch'] ?? '' );
        if ( ! is_string( $this->batch ) || strlen( $this->batch ) > 128 ) return;
        $this->creating = $this->batch === 'new';
        if ( isset( $_GET['manual_remaining'] ) ) { $this->render_remaining(); return; }
        $stored = GML_Manual_Publish::state();
        if ( is_wp_error( $stored ) ) { echo '<p>' . esc_html( $stored->get_error_message() ) . '</p>'; return; }
        if ( in_array( $_POST['manual_action'] ?? '', [ 'hold_preview', 'hold_confirm' ], true ) ) {
            $result = $this->request( $_POST );
            if ( is_wp_error( $result ) ) {
                echo '<div class="notice notice-error inline"><p>' . esc_html( $result->get_error_message() ) . '</p></div>';
            } elseif ( is_array( $result ) ) {
                $this->hold_review( $result );
                return;
            } else {
                echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Protection updated. No translation or retry was requested.', 'gml-translate' ) . '</p></div>';
            }
            $this->batch = '';
            echo '<p><a href="' . esc_url( $this->remaining_url() ) . '">' . esc_html__( 'Reload protection status', 'gml-translate' ) . '</a></p>';
            return;
        }
        $list = GML_Manual_Publish::active_batches( $stored );
        $held = array_diff_key( GML_Manual_Publish::batches( $stored ), $list );
        $base = add_query_arg( [ 'page' => 'gml-translate', 'tab' => 'manual' ], admin_url( 'admin.php' ) );
        if ( $held && ! $this->creating && $this->batch === '' ) {
            $this->hold_list( $held );
            if ( ! $list ) {
                if ( count( $held ) < GML_Manual_Publish::MAX_BATCHES ) echo '<p><a class="button" href="' . esc_url( add_query_arg( 'manual_batch', 'new', $base ) ) . '">' . esc_html__( 'New independent resource batch', 'gml-translate' ) . '</a></p>';
                return;
            }
        }
        if ( $list && ! in_array( $_POST['manual_action'] ?? '', [ 'finish', 'resource_prepare' ], true ) ) {
            $this->batch_list( $list, $base, count( $held ) );
        }
        if ( ! empty( $_POST['manual_action'] ) ) echo '<p><a href="' . esc_url( $base ) . '">' . esc_html__( 'All active batches', 'gml-translate' ) . '</a></p>';
        if ( $this->creating ) { $this->batch = ''; $this->render_resources(); return; }
        if ( count( $list ) + count( $held ) > 1 && $this->batch === '' ) return;
        $active = GML_Manual_Publish::select( $stored, $this->batch );
        if ( is_wp_error( $active ) ) { echo '<p>' . esc_html( $active->get_error_message() ) . '</p>'; return; }
        if ( $active ) $this->batch = $active['id'];
        $mode = $_GET['manual_mode'] ?? ( $_POST['manual_mode'] ?? '' );
        if ( ( is_array( $active ) && ( $active['version'] ?? 0 ) === 2 ) || ( $mode === 'resources' && ! ( is_array( $active ) && ( $active['version'] ?? 0 ) === 1 ) ) ) { $this->render_resources(); return; }
        echo '<p><a href="' . esc_url( add_query_arg( [ 'page'=>'gml-translate', 'tab'=>'manual', 'manual_mode'=>'resources' ], admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Protect drafts, planned categories or published resources', 'gml-translate' ) . '</a></p>';
        echo '<h2>' . esc_html__( 'Prepare manual translations and protect local AI work', 'gml-translate' ) . '</h2><p>' . esc_html__( 'Global AI stays enabled. Choose the protection scope before confirming. The declared text is protected in every language, including existing queued/retry work. This screen does not publish source content or automatically translate other languages.', 'gml-translate' ) . '</p>';
        $preview = null; $shown_error = '';
        if ( isset( $_POST['manual_action'] ) ) {
            $result = $this->request( $_POST );
            if ( is_wp_error( $result ) ) { $shown_error = $result->get_error_code(); echo '<div class="notice notice-error"><p><code>' . esc_html( $shown_error ) . '</code>: ' . esc_html( $result->get_error_message() ) . '</p></div>'; $this->recovery_copy( $_POST ); }
            elseif ( ( $_POST['manual_action'] ?? '' ) === 'finish' ) { echo '<p><a href="' . esc_url( $base ) . '">' . esc_html__( 'Batch finished. Reload the protection list.', 'gml-translate' ) . '</a></p>'; return; }
            elseif ( ( $_POST['manual_action'] ?? '' ) === 'preview' ) $preview = $result;
            else echo '<div class="notice notice-success"><p>' . esc_html__( 'Confirmed. No AI was started or retried; existing manual and automatic text was kept. Review current protection and readiness below.', 'gml-translate' ) . '</p></div>';
        }
        $review = GML_Manual_Publish::review( $this->batch );
        if ( is_wp_error( $review ) ) {
            $active = GML_Manual_Publish::select( GML_Manual_Publish::state(), $this->batch );
            if ( is_array( $active ) ) { echo '<h3>' . esc_html__( 'Protection active', 'gml-translate' ) . '</h3>'; $this->scope_notice( $active ); echo '<p>' . esc_html__( 'Protection details could not be read. Protection was not removed; no unsafe save or force finish is offered.', 'gml-translate' ) . '</p>'; }
            if ( $shown_error !== $review->get_error_code() ) echo '<div class="notice notice-error"><p><code>' . esc_html( $review->get_error_code() ) . '</code>: ' . esc_html( $review->get_error_message() ) . '</p></div>';
            return;
        }
        if ( $review ) {
            echo '<h3>' . esc_html__( 'Protection active', 'gml-translate' ) . '</h3><p><code>' . esc_html( implode( ', ', $review['state']['keys'] ) ) . '</code></p><pre style="white-space:pre-wrap">' . esc_html( $review['state']['source'] ) . '</pre>';
            $this->batch = $review['state']['id'];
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
    private function resource_start( $action, $token = '' ) { $this->start( $action, $token ); echo '<input type="hidden" name="manual_mode" value="resources">'; }
    private function resource_summary( array $snapshot ) {
        echo '<table class="widefat"><thead><tr><th>' . esc_html__( 'Resource', 'gml-translate' ) . '</th><th>' . esc_html__( 'Protection scope and current inventory', 'gml-translate' ) . '</th></tr></thead><tbody>';
        foreach ( $snapshot['resources'] as $r ) {
            $e = $r['entry']; $row = $r['row']; $title = $e['kind'] === 'post' ? ( $row['post_title'] ?? __( 'Removed unpublished draft', 'gml-translate' ) ) : ( $row['name'] ?? $e['name'] );
            echo '<tr><td>' . esc_html( $title ) . '<br><code>' . esc_html( $r['key'] ?: ( $e['kind'] === 'post' ? 'post:' . $e['post_type'] . ':' . $e['id'] : $e['taxonomy'] . ' / ' . $e['slug'] ) ) . '</code></td><td>';
            echo esc_html( $e['scope'] === 'new_assets' ? __( 'New assets only. Existing published content follows normal rules.', 'gml-translate' ) : __( 'First-publication resource, including newly observed fields.', 'gml-translate' ) );
            echo '<p>' . esc_html( $r['inventory_current'] ? __( 'Current complete inventory.', 'gml-translate' ) : ( $r['unpublished_unused'] ? ( $snapshot['state']['id'] !== '' ? __( 'Not published/created yet; protection is active.', 'gml-translate' ) : __( 'Not published/created yet. Confirm below to activate protection.', 'gml-translate' ) ) : __( 'Current inventory is missing or stale. Protection cannot finish yet.', 'gml-translate' ) ) ) . '</p>';
            if ( $r['key'] !== '' ) {
                echo '<p><a href="' . esc_url( add_query_arg( [ 'page'=>'gml-translate','tab'=>'pages' ], admin_url('admin.php') ) ) . '">' . esc_html__( 'Page Progress / refresh current inventory', 'gml-translate' ) . '</a></p>';
                foreach ( $snapshot['state']['languages'] as $lang ) echo '<a style="margin-right:12px" href="' . esc_url( add_query_arg( [ 'page'=>'gml-translate','tab'=>'review','resource'=>$r['key'],'lang'=>$lang ], admin_url('admin.php') ) ) . '">' . esc_html( strtoupper($lang) . ' — ' . __( 'manual inventory editor', 'gml-translate' ) ) . '</a>';
            }
            if ( $e['kind'] === 'term' ) echo '<pre style="white-space:pre-wrap">' . esc_html( $e['description'] ) . '</pre>';
            echo '</td></tr>';
        }
        echo '</tbody></table><p>' . esc_html( sprintf( __( '%d known protected source identities. Further fields are recorded before translation work; the source limit still applies.', 'gml-translate' ), count( $snapshot['state']['hashes'] ) ) ) . '</p>';
        echo '<p>' . esc_html__( 'Source identities can be shared across other pages. This is not an exhaustive affected-URL list. Existing saved translations are reused; this screen creates no translation, AI work or cache purge. Normal content, inventory and manual translation saves retain their existing cache/readiness side effects.', 'gml-translate' ) . '</p>';
        $counts=[]; foreach($snapshot['remaining'] as $gap)$counts[$gap['target_lang']]=($counts[$gap['target_lang']]??0)+1;
        echo '<p class="gml-manual-gaps"><strong>' . esc_html__( 'Live / queued missing translations:', 'gml-translate' ) . '</strong> ';
        if(!$counts)echo esc_html__('None in this snapshot. Check the current inventory before finishing.','gml-translate');
        foreach($counts as $lang=>$count)echo esc_html($lang.': '.$count.' ');echo '</p>';
    }
    private function render_resources() {
        if ( $this->creating || ! $this->batch ) {
            echo '<h2>' . esc_html__( 'Protect drafts, planned categories and published resources', 'gml-translate' ) . '</h2>';
            echo '<p>' . esc_html__( 'For published products, preview the current inventory before editing. Protection covers new assets in all configured languages. Existing translations and global AI settings stay unchanged.', 'gml-translate' ) . '</p>';
        }
        $preview=null;
        if(isset($_POST['manual_action'])) {
            $result=$this->request($_POST);
            if(is_wp_error($result))echo '<div class="notice notice-error"><p><code>'.esc_html($result->get_error_code()).'</code>: '.esc_html($result->get_error_message()).'</p></div>';
            elseif ( ( $_POST['manual_action'] ?? '' ) === 'finish' ) { $this->batch = ''; echo '<p><a href="' . esc_url( $this->remaining_url() ) . '">' . esc_html__( 'Batch finished. Reload the protection list.', 'gml-translate' ) . '</a></p>'; return; }
            elseif(($_POST['manual_action']??'')==='resource_preview')$preview=$result;
            else echo '<div class="notice notice-success"><p>'.esc_html__('Confirmed. No AI was started or retried. Existing translations were kept.','gml-translate').'</p></div>';
        }
        if ( is_array( $result ?? null ) && isset( $result['batch'] ) ) { $this->batch = $result['batch']; $this->creating = false; }
        $state = $this->creating ? null : GML_Manual_Publish::select( GML_Manual_Publish::state(), $this->batch );
        if(is_wp_error($state)) { echo '<div class="notice notice-error"><p>'.esc_html($state->get_error_message()).'</p></div>';return; }
        if(is_array($state)) {
            echo '<h3>'.esc_html__('Protection active','gml-translate').'</h3>';
            $review=GML_Manual_Publish::review( $this->batch );
            if(is_wp_error($review)){echo '<div class="notice notice-error"><p>'.esc_html($review->get_error_message()).'</p></div>';return;}
            $this->resource_summary($review);
            if ( $review['remaining'] ) {
                echo '<p>' . esc_html__( 'If all selected inventories are complete, review historical language tasks and unknown sources used only on other pages. Previewing makes no changes.', 'gml-translate' ) . '</p>';
                $this->hold_form( $this->batch, false );
                echo '<p><a class="button" href="' . esc_url( $this->remaining_url( 1 ) ) . '">' . esc_html__( 'Inspect remaining translations (read only)', 'gml-translate' ) . '</a></p>';
            }
            echo '<p>'.esc_html__('Add missing translations in the inventory editor for every required language. Protection stays active until this batch passes the completion check.','gml-translate').'</p>';
            echo '<p><a href="' . esc_url( $this->remaining_url() ) . '">' . esc_html__( 'Reload this batch', 'gml-translate' ) . '</a></p>';
            $this->resource_start('finish',$review['token']);
            echo '<h3>'.esc_html__('Finish or cancel safely','gml-translate').'</h3><p>'.esc_html__('Every used resource needs its current complete inventory and valid live/queued translations. Unused drafts/category plans may be cancelled only before entering publication/creation and without unresolved shared work. Do not publish a cancelled draft without preparing it again. Future source edits after Finish follow normal AI rules.','gml-translate').'</p><label>'.esc_html__('Type FINISH','gml-translate').' <input name="finish_word" pattern="FINISH" required autocomplete="off"></label>';
            $this->confirmation();submit_button(__('Check completeness and finish protection','gml-translate'),'secondary');echo '</form>';return;
        }
        if($preview) {
            $this->resource_summary($preview);$this->resource_start('resource_prepare',$preview['token']);
            echo '<textarea hidden name="manual_resources">'.esc_textarea(is_string($_POST['manual_resources']??null)?wp_unslash($_POST['manual_resources']):'').'</textarea>';
            foreach(['taxonomy','slug','name','description'] as $k)echo '<textarea hidden name="resource_'.$k.'">'.esc_textarea(is_string($_POST['resource_'.$k]??null)?wp_unslash($_POST['resource_'.$k]):'').'</textarea>';
            $this->confirmation();submit_button(__('Activate resource protection','gml-translate'));echo '</form>';return;
        }
        $this->resource_start('resource_preview');
        echo '<p><label>'.esc_html__('Saved post/page keys or published WooCommerce products (post:product:ID, new assets only), one per line. Maximum 10 including the category plan.','gml-translate').'<textarea name="manual_resources" class="large-text" rows="3">'.esc_textarea(is_string($_POST['manual_resources']??null)?wp_unslash($_POST['manual_resources']):'').'</textarea></label></p>';
        echo '<details><summary>'.esc_html__('Optional new category plan — leave name/slug/description empty to omit','gml-translate').'</summary>';
        foreach(['taxonomy'=>'category','slug'=>'','name'=>'','description'=>''] as $k=>$default) {
            $value=is_string($_POST['resource_'.$k]??null)?wp_unslash($_POST['resource_'.$k]):$default;
            echo '<p><label>'.esc_html(ucfirst($k)).'<br><textarea class="large-text" rows="'.($k==='description'?'3':'1').'" name="resource_'.$k.'" maxlength="8192">'.esc_textarea($value).'</textarea></label></p>';
        }
        echo '</details>';
        submit_button(__('Preview resources and category plan','gml-translate'),'secondary');echo '</form>';
    }

}
