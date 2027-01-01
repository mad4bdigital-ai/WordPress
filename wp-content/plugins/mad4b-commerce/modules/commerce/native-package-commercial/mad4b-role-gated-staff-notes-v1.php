<?php
/**
 * Module: MAD4B Role-Gated Staff Notes V1 (Native Plugin Module)
 * Description: Role-gated inline review notes with native Fluent Boards task assignment
 *              and verified two-step resolution (proof note + confirmation).
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Role_Gated_Staff_Notes_V1', false)) {
final class MAD4B_Role_Gated_Staff_Notes_V1 {
    const OPTION_KEY = 'mad4b_scp_staff_notes_v1';
    const REST_NS    = 'mad4b-scp/v1';
    private static bool $booted = false;

    public static function boot(): void {
        if (self::$booted) return;
        self::$booted = true;
        add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);
        add_action('wp_footer', [__CLASS__, 'render_floating_dock'], 99);
    }

    public static function user_can_manage(): bool {
        $default = current_user_can('manage_options') || current_user_can('edit_others_posts');
        return (bool)apply_filters('mad4b_staff_notes_can_manage', $default);
    }

    public static function get_valid_role_slugs(): array {
        $r = wp_roles();
        return $r ? array_keys($r->roles) : ['administrator'];
    }

    public static function get_all_notes(): array {
        $opt = get_option(self::OPTION_KEY, ['notes' => []]);
        return (is_array($opt) && isset($opt['notes']) && is_array($opt['notes'])) ? $opt['notes'] : [];
    }

    private static function save_all_notes(array $notes): void {
        update_option(self::OPTION_KEY, [
            'updated_at'  => gmdate('c'),
            'notes_count' => count($notes),
            'notes'       => array_values($notes),
        ], false);
    }

    public static function user_can_view_note(array $note, ?WP_User $user = null): bool {
        if ($user === null) {
            if (!is_user_logged_in()) return false;
            $user = wp_get_current_user();
        }
        if (!$user || (int)$user->ID <= 0) return false;
        $user_roles = (array)$user->roles;
        if (empty($user_roles)) return false;
        $targets = array_values(array_unique(array_map('sanitize_key', (array)($note['target_roles'] ?? []))));
        if (empty($targets)) return false;
        if (($note['admin_override'] ?? true) !== false && in_array('administrator', $user_roles, true)) return true;
        return !empty(array_intersect($user_roles, $targets));
    }

    public static function get_visible_notes_for_user(int $post_id = 0, string $slot = '', ?WP_User $user = null, string $status = 'open'): array {
        if ($user === null) {
            if (!is_user_logged_in()) return [];
            $user = wp_get_current_user();
        }
        if (!$user || (int)$user->ID <= 0) return [];
        $out = [];
        foreach (self::get_all_notes() as $n) {
            if (!is_array($n)) continue;
            if ($status !== 'all' && ($n['status'] ?? 'open') !== $status) continue;
            $npid = (int)($n['post_id'] ?? 0);
            if ($post_id > 0 && $npid !== 0 && $npid !== $post_id) continue;
            if ($slot !== '' && ($n['slot'] ?? '') !== $slot) continue;
            if (!self::user_can_view_note($n, $user)) continue;
            $out[] = $n;
        }
        $filtered = apply_filters('mad4b_staff_notes_visible_for_user', $out, $post_id, $slot, $user, $status);
        return is_array($filtered) ? $filtered : $out;
    }

    public static function get_assignable_users(array $target_roles = []): array {
        $roles = array_values(array_unique(array_filter(array_map('sanitize_key', $target_roles))));
        $args = ['number' => 50, 'orderby' => 'display_name', 'order' => 'ASC'];
        if (!empty($roles)) $args['role__in'] = array_unique(array_merge($roles, ['administrator']));
        $users = get_users($args);
        if (empty($users)) $users = get_users(['number' => 30, 'role__in' => ['administrator', 'editor']]);
        return array_map(static fn($u) => ['id' => (int)$u->ID, 'name' => (string)$u->display_name], $users);
    }

    public static function resolve_fluent_board_target(array $note): array {
        global $wpdb;
        $default = ['board_id' => 0, 'assigned_stage_id' => 0, 'completed_stage_id' => 0];
        $bt = $wpdb->prefix . 'fbs_boards';
        $st = $wpdb->prefix . 'fbs_board_terms';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $bt)) !== $bt) return $default;
        $board_id = (int)$wpdb->get_var("SELECT id FROM {$bt} WHERE title LIKE '%Content Readiness%' ORDER BY id ASC LIMIT 1");
        if ($board_id <= 0) $board_id = (int)$wpdb->get_var("SELECT id FROM {$bt} ORDER BY id ASC LIMIT 1");
        if ($board_id > 0 && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $st)) === $st) {
            $stages = $wpdb->get_results($wpdb->prepare("SELECT id, title FROM {$st} WHERE board_id=%d AND type='stage' ORDER BY position ASC", $board_id));
            $assigned_id = 0; $completed_id = 0; $first_id = 0;
            foreach ($stages as $s) {
                $sid = (int)$s->id; $ttl = strtolower((string)$s->title);
                if ($first_id === 0) $first_id = $sid;
                if ($assigned_id === 0 && (str_contains($ttl, 'assign') || str_contains($ttl, 'progress'))) $assigned_id = $sid;
                if ($completed_id === 0 && (str_contains($ttl, 'complet') || str_contains($ttl, 'closed') || str_contains($ttl, 'done'))) $completed_id = $sid;
            }
            $default = ['board_id' => $board_id, 'assigned_stage_id' => $assigned_id ?: $first_id, 'completed_stage_id' => $completed_id];
        }
        $filtered = apply_filters('mad4b_staff_notes_fluent_board_target', $default, $note);
        return is_array($filtered) ? $filtered : $default;
    }

    public static function assign_note_to_fluent_board(string $note_id, int $assignee_id, int $actor_id = 0): array {
        $notes = self::get_all_notes();
        $idx = null;
        foreach ($notes as $i => $n) { if (($n['note_id'] ?? '') === $note_id) { $idx = $i; break; } }
        if ($idx === null) return ['ok' => false, 'code' => 404, 'error' => 'Note not found'];
        $assignee = get_userdata($assignee_id);
        if (!$assignee) return ['ok' => false, 'code' => 404, 'error' => 'Assignee user not found'];
        $note = $notes[$idx];
        $fb = self::resolve_fluent_board_target($note);
        $tid = (int)($note['fluent_task_id'] ?? 0);
        $sync = 'skipped_no_fluent_boards';
        $url = '';
        if ($fb['board_id'] > 0 && class_exists('\FluentBoards\App\Models\Task')) {
            try {
                $task = $tid > 0 ? \FluentBoards\App\Models\Task::find($tid) : null;
                if (!$task && class_exists('\FluentBoards\App\Services\TaskService')) {
                    $pid = (int)($note['post_id'] ?? 0);
                    $svc = new \FluentBoards\App\Services\TaskService();
                    $task = $svc->createTask([
                        'title'       => mb_substr('[' . ($pid > 0 ? '#' . $pid : 'Global') . '] ' . (string)($note['title'] ?? 'Staff Note'), 0, 190),
                        'description' => (string)($note['message'] ?? '') . "\n\nSource: Staff Notes (" . $note_id . ")\nRoles: " . implode(', ', (array)($note['target_roles'] ?? [])) . "\nURL: " . ($pid > 0 ? get_permalink($pid) : home_url('/')),
                        'stage_id'    => $fb['assigned_stage_id'] ?: null,
                        'priority'    => in_array(($note['severity'] ?? ''), ['critical', 'action_required'], true) ? 'high' : 'medium',
                        'status'      => 'open',
                        'source'      => 'mad4b-staff-notes',
                        'created_by'  => $actor_id > 0 ? $actor_id : get_current_user_id(),
                    ], $fb['board_id']);
                }
                if ($task && isset($task->id)) {
                    $tid = (int)$task->id;
                    if (method_exists($task, 'assignees')) $task->assignees()->sync([$assignee_id]);
                    $sync = 'synced';
                    $url = admin_url('admin.php?page=fluent-boards#/boards/' . $fb['board_id'] . '/tasks/' . $tid);
                }
            } catch (\Throwable $e) {
                $sync = 'error: ' . $e->getMessage();
            }
        }
        $notes[$idx] = array_merge($notes[$idx], [
            'assignee_id' => $assignee_id, 'assignee_name' => (string)$assignee->display_name,
            'assigned_at' => gmdate('c'), 'assigned_by' => $actor_id > 0 ? $actor_id : get_current_user_id(),
            'fluent_board_id' => (int)$fb['board_id'], 'fluent_task_id' => $tid,
            'fluent_task_url' => $url, 'fluent_sync' => $sync, 'updated_at' => gmdate('c'),
        ]);
        self::save_all_notes($notes);
        return ['ok' => true, 'code' => 200, 'note' => $notes[$idx]];
    }

    public static function upsert_note(array $payload): array {
        $valid_roles = self::get_valid_role_slugs();
        $target_roles = [];
        foreach ((array)($payload['target_roles'] ?? []) as $r) {
            $rk = sanitize_key((string)$r);
            if ($rk !== '' && in_array($rk, $valid_roles, true)) $target_roles[] = $rk;
        }
        $target_roles = array_values(array_unique($target_roles)) ?: ['administrator'];
        $sev = sanitize_key((string)($payload['severity'] ?? 'info'));
        if (!in_array($sev, ['info', 'warning', 'critical', 'action_required'], true)) $sev = 'info';
        $slot = sanitize_key((string)($payload['slot'] ?? 'timeline_header')) ?: 'timeline_header';
        $now = gmdate('c');
        $note_id = sanitize_key((string)($payload['note_id'] ?? ''));
        if ($note_id === '') $note_id = 'sn_' . substr(md5(($payload['post_id'] ?? 0) . '|' . wp_generate_uuid4()), 0, 12);
        $rec = [
            'note_id' => $note_id, 'post_id' => (int)($payload['post_id'] ?? 0), 'slot' => $slot,
            'target_roles' => $target_roles,
            'admin_override' => array_key_exists('admin_override', $payload) ? (bool)$payload['admin_override'] : true,
            'severity' => $sev, 'title' => sanitize_text_field((string)($payload['title'] ?? 'Staff Note')),
            'message' => sanitize_textarea_field((string)($payload['message'] ?? '')),
            'source' => sanitize_text_field((string)($payload['source'] ?? 'mad4b-control-plane-mcp')),
            'status' => in_array(($payload['status'] ?? 'open'), ['open', 'resolved'], true) ? ($payload['status'] ?? 'open') : 'open',
            'updated_at' => $now,
        ];
        $notes = self::get_all_notes();
        $found = false;
        foreach ($notes as $i => $ex) {
            if (($ex['note_id'] ?? '') === $note_id) { $rec = array_merge($ex, $rec); $notes[$i] = $rec; $found = true; break; }
        }
        if (!$found) { $rec['created_at'] = $now; $notes[] = $rec; }
        self::save_all_notes($notes);
        return $rec;
    }

    public static function resolve_note(string $note_id, int $user_id = 0, string $resolution_note = '', bool $verified = false): ?array {
        $notes = self::get_all_notes();
        foreach ($notes as $i => $n) {
            if (($n['note_id'] ?? '') === $note_id) {
                $u = $user_id > 0 ? get_userdata($user_id) : null;
                $notes[$i]['status'] = 'resolved';
                $notes[$i]['resolution_verified'] = $verified;
                $notes[$i]['resolution_note'] = sanitize_textarea_field($resolution_note);
                $notes[$i]['resolved_at'] = gmdate('c');
                $notes[$i]['resolved_by'] = $user_id;
                $notes[$i]['resolved_by_name'] = $u ? (string)$u->display_name : '';
                $notes[$i]['updated_at'] = gmdate('c');
                $tid = (int)($notes[$i]['fluent_task_id'] ?? 0);
                if ($tid > 0 && class_exists('\FluentBoards\App\Models\Task')) {
                    try {
                        $fb = self::resolve_fluent_board_target($notes[$i]);
                        $task = \FluentBoards\App\Models\Task::find($tid);
                        if ($task) {
                            if (!empty($fb['completed_stage_id'])) $task->stage_id = (int)$fb['completed_stage_id'];
                            $task->status = 'closed';
                            $task->save();
                        }
                    } catch (\Throwable $e) {
                        $notes[$i]['fluent_close_error'] = $e->getMessage();
                    }
                }
                self::save_all_notes($notes);
                return $notes[$i];
            }
        }
        return null;
    }

    public static function delete_note(string $note_id): bool {
        $notes = self::get_all_notes();
        $filtered = array_values(array_filter($notes, static fn($n) => ($n['note_id'] ?? '') !== $note_id));
        if (count($filtered) === count($notes)) return false;
        self::save_all_notes($filtered);
        return true;
    }

    public static function register_rest_routes(): void {
        register_rest_route(self::REST_NS, '/staff-notes/roles', [
            'methods' => 'GET',
            'permission_callback' => static fn() => is_user_logged_in() && self::user_can_manage(),
            'callback' => static fn() => new WP_REST_Response(['status' => 'ok', 'roles' => ($r = wp_roles()) ? $r->get_names() : []], 200),
        ]);
        register_rest_route(self::REST_NS, '/staff-notes', [
            'methods' => 'GET',
            'permission_callback' => static fn() => is_user_logged_in(),
            'callback' => static function (WP_REST_Request $req) {
                $notes = self::get_visible_notes_for_user((int)($req->get_param('post_id') ?: 0), sanitize_key((string)($req->get_param('slot') ?: '')), wp_get_current_user(), sanitize_key((string)($req->get_param('status') ?: 'open')) ?: 'open');
                return new WP_REST_Response(['status' => 'ok', 'count' => count($notes), 'notes' => $notes], 200);
            },
        ]);
        register_rest_route(self::REST_NS, '/staff-notes', [
            'methods' => 'POST',
            'permission_callback' => static fn() => self::user_can_manage(),
            'callback' => static function (WP_REST_Request $req) {
                $p = (array)$req->get_json_params() ?: $req->get_params();
                if (empty($p['message'])) return new WP_REST_Response(['status' => 'error', 'message' => 'message is required'], 400);
                return new WP_REST_Response(['status' => 'ok', 'note' => self::upsert_note($p)], 201);
            },
        ]);
        register_rest_route(self::REST_NS, '/staff-notes/(?P<note_id>[a-zA-Z0-9_\-]+)/assign', [
            'methods' => 'POST',
            'permission_callback' => static fn() => is_user_logged_in(),
            'callback' => static function (WP_REST_Request $req) {
                $nid = sanitize_key((string)$req->get_param('note_id'));
                $target = null;
                foreach (self::get_all_notes() as $n) { if (($n['note_id'] ?? '') === $nid) { $target = $n; break; } }
                if (!$target) return new WP_REST_Response(['status' => 'not_found'], 404);
                $user = wp_get_current_user();
                if (!self::user_can_view_note($target, $user)) return new WP_REST_Response(['status' => 'forbidden'], 403);
                $p = (array)$req->get_json_params() ?: $req->get_params();
                $uid = !empty($p['assign_self']) ? (int)$user->ID : (int)($p['assignee_id'] ?? 0);
                if ($uid <= 0) return new WP_REST_Response(['status' => 'error', 'message' => 'Select a user or choose Assign Me'], 400);
                $res = self::assign_note_to_fluent_board($nid, $uid, (int)$user->ID);
                return new WP_REST_Response($res['ok'] ? ['status' => 'ok', 'note' => $res['note']] : ['status' => 'error', 'message' => $res['error']], $res['code']);
            },
        ]);
        register_rest_route(self::REST_NS, '/staff-notes/(?P<note_id>[a-zA-Z0-9_\-]+)/resolve', [
            'methods' => 'POST',
            'permission_callback' => static fn() => is_user_logged_in(),
            'callback' => static function (WP_REST_Request $req) {
                $nid = sanitize_key((string)$req->get_param('note_id'));
                $target = null;
                foreach (self::get_all_notes() as $n) { if (($n['note_id'] ?? '') === $nid) { $target = $n; break; } }
                if (!$target) return new WP_REST_Response(['status' => 'not_found'], 404);
                if (!self::user_can_view_note($target, wp_get_current_user())) return new WP_REST_Response(['status' => 'forbidden'], 403);
                $p = (array)$req->get_json_params() ?: $req->get_params();
                $verified = !empty($p['verified']) && filter_var($p['verified'], FILTER_VALIDATE_BOOLEAN);
                $txt = trim((string)($p['resolution_note'] ?? ''));
                if (!$verified) return new WP_REST_Response(['status' => 'error', 'message' => 'Verification confirmation checkbox is required'], 400);
                if (mb_strlen($txt) < 5) return new WP_REST_Response(['status' => 'error', 'message' => 'Verification note must be at least 5 characters'], 400);
                return new WP_REST_Response(['status' => 'ok', 'note' => self::resolve_note($nid, get_current_user_id(), $txt, true)], 200);
            },
        ]);
        register_rest_route(self::REST_NS, '/staff-notes/(?P<note_id>[a-zA-Z0-9_\-]+)', [
            'methods' => 'DELETE',
            'permission_callback' => static fn() => current_user_can('manage_options'),
            'callback' => static fn(WP_REST_Request $req) => new WP_REST_Response(['status' => ($ok = self::delete_note(sanitize_key((string)$req->get_param('note_id')))) ? 'ok' : 'not_found'], $ok ? 200 : 404),
        ]);
    }

    public static function render_for_slot(int $post_id, string $slot = 'timeline_header'): string {
        if (!is_user_logged_in()) return '';
        $notes = self::get_visible_notes_for_user($post_id, $slot, wp_get_current_user(), 'open');
        if (empty($notes)) return '';
        $html = '<div class="mad4b-sn-inline" data-role="staff_notes_slot" data-slot="' . esc_attr($slot) . '">';
        foreach ($notes as $n) {
            $roles_lbl = implode(' · ', array_map(static fn($r) => ucwords(str_replace('_', ' ', $r)), (array)($n['target_roles'] ?? [])));
            $sev = esc_attr((string)($n['severity'] ?? 'info'));
            $html .= '<div class="mad4b-sn-card is-' . $sev . '" data-note-id="' . esc_attr((string)$n['note_id']) . '"><span class="mad4b-sn-roles">[' . esc_html($roles_lbl) . ']</span> <strong>' . esc_html((string)($n['title'] ?? '')) . ':</strong> <span>' . esc_html((string)($n['message'] ?? '')) . '</span></div>';
        }
        return $html . '</div>';
    }

    public static function render_floating_dock(): void {
        if (is_admin() || !is_user_logged_in()) return;
        $notes = self::get_visible_notes_for_user((int)get_queried_object_id(), '', wp_get_current_user(), 'open');
        if (empty($notes)) return;
        $rest_base = esc_url_raw(rest_url(self::REST_NS . '/staff-notes/'));
        $nonce = wp_create_nonce('wp_rest');
        $cur_uid = (int)get_current_user_id();
        ?>
<style id="mad4b-sn-dock-css">
.mad4b-sn-dock{position:fixed;bottom:16px;inset-inline-start:16px;z-index:99998;width:390px;max-width:calc(100vw - 32px);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:12px;line-height:1.4;box-sizing:border-box}
.mad4b-sn-dock *{box-sizing:border-box}
.mad4b-sn-dock>details{background:#0f172a;color:#f8fafc;border:1px solid #334155;border-radius:12px;box-shadow:0 12px 32px rgba(15,23,42,.38);overflow:hidden}
.mad4b-sn-dock summary{list-style:none;cursor:pointer;padding:9px 13px;font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:space-between;gap:8px;user-select:none;color:#f8fafc}
.mad4b-sn-dock summary::-webkit-details-marker{display:none}
.mad4b-sn-badge{background:#38bdf8;color:#0f172a;border-radius:999px;padding:1px 7px;font-size:10.5px;font-weight:800;line-height:1.3}
.mad4b-sn-list{max-height:60vh;overflow-y:auto;padding:9px 10px 10px;background:#f8fafc;color:#0f172a;display:flex;flex-direction:column;gap:8px}
.mad4b-sn-card{background:#fff;border:1px solid #cbd5e1;border-inline-start:4px solid #3b82f6;border-radius:8px;padding:9px 10px;font-size:11.5px;line-height:1.45}
.mad4b-sn-card.is-warning{border-inline-start-color:#d97706}
.mad4b-sn-card.is-critical,.mad4b-sn-card.is-action_required{border-inline-start-color:#dc2626}
.mad4b-sn-roles{display:inline-block;font-size:9.5px;font-weight:700;color:#1e40af;background:#dbeafe;border-radius:999px;padding:2px 7px;line-height:1.3;margin-bottom:4px}
.mad4b-sn-assigned{margin-top:6px;padding:4px 7px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:6px;font-size:10.5px;color:#1e3a8a;display:flex;align-items:center;justify-content:space-between;gap:6px;flex-wrap:wrap}
.mad4b-sn-assigned a{color:#1d4ed8;font-weight:700;text-decoration:underline;font-size:10.5px}
.mad4b-sn-actions{display:flex;align-items:center;gap:5px;margin-top:7px;flex-wrap:wrap}
.mad4b-sn-sel{all:unset;box-sizing:border-box;flex:1 1 130px;min-width:110px;background:#fff!important;color:#0f172a!important;border:1px solid #cbd5e1!important;border-radius:6px!important;padding:4px 6px!important;font-size:10.5px!important;line-height:1.3!important;appearance:auto!important;cursor:pointer}
.mad4b-sn-btn{all:unset;box-sizing:border-box;display:inline-flex!important;align-items:center!important;justify-content:center!important;cursor:pointer!important;border:1px solid #cbd5e1!important;background:#f1f5f9!important;color:#0f2e4a!important;border-radius:6px!important;padding:4px 8px!important;font-size:10.5px!important;font-weight:600!important;line-height:1.2!important;white-space:nowrap!important;width:auto!important;height:auto!important;min-height:0!important;text-transform:none!important;letter-spacing:0!important}
.mad4b-sn-btn:hover{background:#0f2e4a!important;color:#fff!important;border-color:#0f2e4a!important}
.mad4b-sn-btn.is-primary{background:#0f2e4a!important;color:#fff!important;border-color:#0f2e4a!important}
.mad4b-sn-btn.is-resolve{background:#ecfdf5!important;color:#065f46!important;border-color:#6ee7b7!important}
.mad4b-sn-btn.is-confirm{background:#059669!important;color:#fff!important;border-color:#059669!important}
.mad4b-sn-verify-box{margin-top:7px;padding:8px;background:#f8fafc;border:1px dashed #94a3b8;border-radius:7px;display:none;flex-direction:column;gap:6px}
.mad4b-sn-verify-box.is-open{display:flex}
.mad4b-sn-verify-note{all:unset;box-sizing:border-box;width:100%!important;background:#fff!important;border:1px solid #cbd5e1!important;border-radius:5px!important;padding:5px 7px!important;font-size:11px!important;color:#0f172a!important;min-height:44px!important;resize:vertical}
.mad4b-sn-chk{display:flex;align-items:center;gap:6px;font-size:10.5px;color:#0f2e4a;font-weight:600;cursor:pointer}
.mad4b-sn-msg{font-size:10.5px;color:#b91c1c;margin-top:3px}
.mad4b-sn-msg.is-ok{color:#047857}
</style>
<div class="mad4b-sn-dock" data-role="mad4b_staff_notes_dock">
<details>
<summary><span>🛠 Staff Notes (Role-Gated)</span><span class="mad4b-sn-badge"><?php echo count($notes); ?></span></summary>
<div class="mad4b-sn-list">
<?php foreach ($notes as $n):
  $nid = (string)($n['note_id'] ?? '');
  $roles_lbl = implode(' · ', array_map(static fn($r) => ucwords(str_replace('_', ' ', $r)), (array)($n['target_roles'] ?? [])));
  $users = self::get_assignable_users((array)($n['target_roles'] ?? []));
  $aid = (int)($n['assignee_id'] ?? 0); $aname = (string)($n['assignee_name'] ?? '');
  $ftid = (int)($n['fluent_task_id'] ?? 0); $furl = (string)($n['fluent_task_url'] ?? '');
?>
<div class="mad4b-sn-card is-<?php echo esc_attr((string)($n['severity'] ?? 'info')); ?>" data-note-id="<?php echo esc_attr($nid); ?>">
<span class="mad4b-sn-roles"><?php echo esc_html($roles_lbl); ?></span>
<div style="font-weight:700;color:#0f2e4a;margin-bottom:2px;"><?php echo esc_html((string)($n['title'] ?? '')); ?></div>
<div style="color:#334155;"><?php echo esc_html((string)($n['message'] ?? '')); ?></div>
<div class="mad4b-sn-assigned" data-assigned-box <?php echo $aname === '' ? 'style="display:none"' : ''; ?>>
  <span>Assigned: <strong data-assigned-name><?php echo esc_html($aname); ?></strong></span>
  <span data-fb-link><?php if ($ftid > 0 && $furl !== ''): ?><a href="<?php echo esc_url($furl); ?>" target="_blank" rel="noopener">Board #<?php echo $ftid; ?> ↗</a><?php endif; ?></span>
</div>
<div class="mad4b-sn-actions">
  <select class="mad4b-sn-sel" data-assign-select aria-label="Assign user">
    <option value="">— Assign via Fluent Boards —</option>
    <?php foreach ($users as $u): ?>
      <option value="<?php echo (int)$u['id']; ?>" <?php selected($aid, (int)$u['id']); ?>><?php echo esc_html($u['name'] . ((int)$u['id'] === $cur_uid ? ' (Me)' : '')); ?></option>
    <?php endforeach; ?>
  </select>
  <button type="button" class="mad4b-sn-btn is-primary" data-assign-btn="<?php echo esc_attr($nid); ?>">Assign</button>
  <button type="button" class="mad4b-sn-btn" data-self-assign-btn="<?php echo esc_attr($nid); ?>">Assign Me</button>
  <button type="button" class="mad4b-sn-btn is-resolve" data-open-verify="<?php echo esc_attr($nid); ?>">✓ Resolve…</button>
</div>
<div class="mad4b-sn-verify-box" data-verify-box>
  <textarea class="mad4b-sn-verify-note" data-verify-note placeholder="Verification note / proof (min 5 chars)…"></textarea>
  <label class="mad4b-sn-chk"><input type="checkbox" data-verify-chk> I confirm this item is verified &amp; complete</label>
  <div style="display:flex;gap:6px;justify-content:flex-end;">
    <button type="button" class="mad4b-sn-btn" data-cancel-verify>Cancel</button>
    <button type="button" class="mad4b-sn-btn is-confirm" data-confirm-resolve="<?php echo esc_attr($nid); ?>">Confirm Resolve</button>
  </div>
</div>
<div class="mad4b-sn-msg" data-note-msg></div>
</div>
<?php endforeach; ?>
</div></details></div>
<script>(function(){
var base=<?php echo wp_json_encode($rest_base); ?>,nonce=<?php echo wp_json_encode($nonce); ?>;
function msg(c,t,ok){var m=c.querySelector("[data-note-msg]");if(m){m.textContent=t||"";m.classList.toggle("is-ok",!!ok);}}
function assign(c,nid,payload,b){
 var o=b.textContent;b.disabled=true;b.textContent="…";msg(c,"",0);
 fetch(base+encodeURIComponent(nid)+"/assign",{method:"POST",headers:{"Content-Type":"application/json","X-WP-Nonce":nonce},body:JSON.stringify(payload)})
 .then(function(r){return r.json().then(function(d){return{ok:r.ok,d:d};});})
 .then(function(x){b.disabled=false;b.textContent=o;if(!x.ok){msg(c,(x.d&&x.d.message)||"Assign failed",0);return;}
  var n=x.d.note||{},bx=c.querySelector("[data-assigned-box]"),nm=c.querySelector("[data-assigned-name]"),lk=c.querySelector("[data-fb-link]");
  if(bx)bx.style.display="flex";if(nm)nm.textContent=n.assignee_name||"";
  if(lk&&n.fluent_task_id&&n.fluent_task_url)lk.innerHTML='<a href="'+n.fluent_task_url+'" target="_blank" rel="noopener">Board #'+n.fluent_task_id+' ↗</a>';
  msg(c,"Assigned"+(n.fluent_task_id?" (Fluent Task #"+n.fluent_task_id+")":""),1);
 }).catch(function(){b.disabled=false;b.textContent=o;msg(c,"Network error",0);});
}
document.addEventListener("click",function(e){
 var a=e.target.closest("[data-assign-btn]");if(a){var c=a.closest(".mad4b-sn-card"),u=parseInt(c.querySelector("[data-assign-select]").value||"0",10);if(!u){msg(c,"Pick a user first",0);return;}assign(c,a.getAttribute("data-assign-btn"),{assignee_id:u},a);return;}
 var s=e.target.closest("[data-self-assign-btn]");if(s){assign(s.closest(".mad4b-sn-card"),s.getAttribute("data-self-assign-btn"),{assign_self:true},s);return;}
 var o=e.target.closest("[data-open-verify]");if(o){o.closest(".mad4b-sn-card").querySelector("[data-verify-box]").classList.toggle("is-open");return;}
 var v=e.target.closest("[data-cancel-verify]");if(v){var c3=v.closest(".mad4b-sn-card");c3.querySelector("[data-verify-box]").classList.remove("is-open");msg(c3,"",0);return;}
 var r=e.target.closest("[data-confirm-resolve]");if(r){
  var c4=r.closest(".mad4b-sn-card"),nid=r.getAttribute("data-confirm-resolve"),txt=(c4.querySelector("[data-verify-note]").value||"").trim(),chk=!!c4.querySelector("[data-verify-chk]").checked;
  if(!chk){msg(c4,"Check verification box first.",0);return;}if(txt.length<5){msg(c4,"Enter verification note (min 5 chars).",0);return;}
  var o2=r.textContent;r.disabled=true;r.textContent="…";msg(c4,"",0);
  fetch(base+encodeURIComponent(nid)+"/resolve",{method:"POST",headers:{"Content-Type":"application/json","X-WP-Nonce":nonce},body:JSON.stringify({verified:true,resolution_note:txt})})
  .then(function(rs){return rs.json().then(function(d){return{ok:rs.ok,d:d};});})
  .then(function(x){if(!x.ok){r.disabled=false;r.textContent=o2;msg(c4,(x.d&&x.d.message)||"Resolve failed",0);return;}
   c4.remove();var left=document.querySelectorAll(".mad4b-sn-dock .mad4b-sn-card").length,bd=document.querySelector(".mad4b-sn-badge");
   if(bd)bd.textContent=String(left);if(left===0){var dk=document.querySelector(".mad4b-sn-dock");if(dk)dk.remove();}
  }).catch(function(){r.disabled=false;r.textContent=o2;msg(c4,"Network error",0);});
 }
});
})();</script>
        <?php
    }
}
}
