<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_mcpconnector\local;

/**
 * Site settings read and written through the tree of Site administration,
 * as its settings pages: a setting is reachable only if a page of the tree
 * offers it, the setting validates and writes its own value
 * (admin_setting::write_setting, through admin_write_settings, which also
 * runs its update callbacks and logs the change), and settings forced in
 * config.php cannot change. Nothing outside the tree is ever written.
 *
 * Only for site administrators (or moodle/site:config in the system context),
 * and each page's own capability on top.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class site_config {
    /** Masked value of passwords. */
    private const MASK = '********';

    /** Most choices listed per setting. */
    private const MAXCHOICES = 200;

    /**
     * Requires a site administrator, or moodle/site:config in the system
     * context.
     */
    public static function require_access(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        if (!is_siteadmin()) {
            require_capability('moodle/site:config', \context_system::instance());
        }
    }

    /**
     * Every setting of the tree the user's pages offer, by key ("name" for
     * core settings, "plugin/name" for plugins'), with its page.
     *
     * @return array<string,array{setting: \admin_setting, page: \admin_settingpage}>
     */
    public static function index(): array {
        $index = [];
        $walk = function ($node) use (&$walk, &$index): void {
            if ($node instanceof \admin_category) {
                foreach ($node->get_children() as $child) {
                    $walk($child);
                }
                return;
            }
            if (!$node instanceof \admin_settingpage || !$node->check_access()) {
                return;
            }
            foreach ($node->settings as $setting) {
                if (!empty($setting->nosave) || $setting->name === '') {
                    continue;
                }
                $key = self::key($setting);
                if (!isset($index[$key])) {
                    $index[$key] = ['setting' => $setting, 'page' => $node];
                }
            }
        };
        $walk(admin_get_root(true));
        return $index;
    }

    /**
     * The key of a setting.
     *
     * @param \admin_setting $setting
     * @return string
     */
    public static function key(\admin_setting $setting): string {
        return empty($setting->plugin) ? $setting->name : $setting->plugin . '/' . $setting->name;
    }

    /**
     * The type of a setting, without its namespace or prefix (configtext,
     * configselect…).
     *
     * @param \admin_setting $setting
     * @return string
     */
    private static function type(\admin_setting $setting): string {
        $class = get_class($setting);
        $pos = strrpos($class, '\\');
        if ($pos !== false) {
            $class = substr($class, $pos + 1);
        }
        return preg_replace('/^admin_setting_/', '', $class);
    }

    /**
     * Whether a setting holds a password (never shown).
     *
     * @param \admin_setting $setting
     * @return bool
     */
    private static function is_password(\admin_setting $setting): bool {
        return str_contains(self::type($setting), 'password');
    }

    /**
     * Whether config.php forces the setting (shown as "defined in
     * config.php" on the page).
     *
     * @param \admin_setting $setting
     * @return bool
     */
    public static function is_forced(\admin_setting $setting): bool {
        global $CFG;
        if (empty($setting->plugin)) {
            $forceable = !method_exists($setting, 'is_forceable') || $setting->is_forceable();
            return $forceable && array_key_exists($setting->name, $CFG->config_php_settings);
        }
        return isset($CFG->forced_plugin_settings[$setting->plugin])
            && array_key_exists($setting->name, $CFG->forced_plugin_settings[$setting->plugin]);
    }

    /**
     * The current value of a setting, passwords masked.
     *
     * @param \admin_setting $setting
     * @return mixed
     */
    public static function value(\admin_setting $setting) {
        $value = $setting->get_setting();
        if (self::is_password($setting)) {
            return ($value === null || $value === '') ? '' : self::MASK;
        }
        if (is_array($value) && $setting instanceof \admin_setting_configduration && isset($value['v'], $value['u'])) {
            // In seconds, as it is stored and written.
            return (int) $value['v'] * (int) $value['u'];
        }
        if (is_array($value) && self::type($setting) === 'configmulticheckbox') {
            return array_map('strval', array_keys(array_filter($value)));
        }
        return $value;
    }

    /**
     * The choices of a select-like setting.
     *
     * @param \admin_setting $setting
     * @return array<string,string>|null Labels by value, null if it has none.
     */
    private static function choices(\admin_setting $setting): ?array {
        if (!method_exists($setting, 'load_choices') || !property_exists($setting, 'choices')) {
            return null;
        }
        if (!$setting->load_choices() || !is_array($setting->choices)) {
            return null;
        }
        $choices = [];
        foreach ($setting->choices as $value => $label) {
            if (is_array($label)) {
                // Option groups.
                foreach ($label as $subvalue => $sublabel) {
                    $choices[(string) $subvalue] = trim(strip_tags((string) $sublabel));
                }
                continue;
            }
            $choices[(string) $value] = trim(strip_tags((string) $label));
        }
        return $choices;
    }

    /**
     * Describes a setting.
     *
     * @param \admin_setting $setting
     * @param \admin_settingpage $page
     * @return array
     */
    public static function describe(\admin_setting $setting, \admin_settingpage $page): array {
        $choices = self::choices($setting);
        $list = [];
        foreach (array_slice($choices ?? [], 0, self::MAXCHOICES, true) as $value => $label) {
            $list[] = ['value' => (string) $value, 'label' => $label];
        }
        $default = $setting->get_defaultsetting();
        $password = self::is_password($setting);
        return [
            'name' => self::key($setting),
            'label' => trim(strip_tags((string) $setting->visiblename)),
            'description' => trim(html_to_text((string) $setting->description, 0, false)),
            'type' => self::type($setting),
            'value' => json_encode(self::value($setting)),
            'default' => json_encode($password && $default ? self::MASK : $default),
            'forced' => self::is_forced($setting),
            'password' => $password,
            'section' => $page->name,
            'sectionname' => trim(strip_tags((string) $page->visiblename)),
            'choices' => $list,
            'morechoices' => max(0, count($choices ?? []) - self::MAXCHOICES),
        ];
    }

    /**
     * The settings matching a text in their name, label or description.
     *
     * @param array $index
     * @param string $query
     * @return array
     */
    public static function search(array $index, string $query): array {
        $query = \core_text::strtolower(trim($query));
        $found = [];
        foreach ($index as $key => $entry) {
            $setting = $entry['setting'];
            $haystack = \core_text::strtolower($key . ' ' . strip_tags((string) $setting->visiblename) . ' '
                . strip_tags((string) $setting->description));
            if (str_contains($haystack, $query)) {
                $found[$key] = $entry;
            }
        }
        return $found;
    }

    /**
     * What the page would submit for a value: converts plain values to the
     * inputs of composite settings, and refuses values a select or a
     * checkbox would silently ignore.
     *
     * @param \admin_setting $setting
     * @param mixed $value
     * @return mixed
     */
    private static function input(\admin_setting $setting, $value) {
        $key = self::key($setting);
        $type = self::type($setting);
        $bad = function (string $reason) use ($key): void {
            reject::because('error_configvalue', (object) ['name' => $key, 'reason' => $reason]);
        };
        if (is_bool($value)) {
            $value = (int) $value;
        }
        if ($setting instanceof \admin_setting_configcheckbox) {
            $yes = (string) $setting->yes;
            $no = (string) $setting->no;
            $value = (string) $value;
            if ($value !== $yes && $value !== $no && $value !== '1' && $value !== '0') {
                $bad("expected true/false ({$yes} or {$no})");
            }
            return ($value === $yes || ($value === '1' && $no !== '1')) ? $yes : $no;
        }
        if ($setting instanceof \admin_setting_configduration) {
            if (is_array($value)) {
                return $value;
            }
            if (!is_numeric($value)) {
                $bad('expected a number of seconds');
            }
            return ['v' => (int) $value, 'u' => 1];
        }
        if ($setting instanceof \admin_setting_configtime) {
            if (is_array($value)) {
                return $value;
            }
            if (!preg_match('/^(\d{1,2}):(\d{2})$/', (string) $value, $m)) {
                $bad('expected a time as HH:MM');
            }
            return ['h' => (int) $m[1], 'm' => (int) $m[2]];
        }
        $choices = self::choices($setting);
        $multi = $setting instanceof \admin_setting_configmultiselect || $setting instanceof \admin_setting_configmulticheckbox;
        if ($multi) {
            if (is_string($value)) {
                $value = $value === '' ? [] : explode(',', $value);
            }
            if (!is_array($value)) {
                $bad('expected a list of values');
            }
            $value = array_map('strval', array_values($value));
            if ($choices !== null) {
                foreach ($value as $one) {
                    if (!array_key_exists($one, $choices)) {
                        $bad('"' . $one . '" is not one of the choices (get_site_config lists them)');
                    }
                }
            }
            if ($setting instanceof \admin_setting_configmulticheckbox) {
                return ['xxxxx' => 1] + array_fill_keys($value, 1);
            }
            return ['xxxxx' => 'xxxxx'] + $value;
        }
        if (is_array($value)) {
            return $value;
        }
        $value = $value === null ? '' : (string) $value;
        if ($choices !== null && $setting instanceof \admin_setting_configselect && !array_key_exists($value, $choices)) {
            $bad('"' . $value . '" is not one of the choices (get_site_config lists them)');
        }
        return $value;
    }

    /**
     * Changes settings: all of them, or none if one fails.
     *
     * @param array $settings Values by key.
     * @param bool $validateonly
     * @return array{changes: array, warnings: array}
     */
    public static function apply(array $settings, bool $validateonly): array {
        global $CFG, $DB;
        if (!$settings) {
            reject::because('error_confignothing');
        }
        $index = self::index();
        $targets = [];
        foreach ($settings as $key => $value) {
            $key = (string) $key;
            if (!isset($index[$key])) {
                reject::because('error_configunknown', $key);
            }
            $setting = $index[$key]['setting'];
            if (self::is_forced($setting)) {
                reject::because('error_configforced', $key);
            }
            if (self::is_password($setting) && $value === self::MASK) {
                reject::because('error_configmask', $key);
            }
            $targets[$key] = [$setting, self::input($setting, $value)];
        }

        // Validate every value by writing it inside a transaction that is
        // always undone: settings validate as they write.
        $before = [];
        $wanted = [];
        $errors = [];
        $memory = [];
        foreach ($targets as $key => [$setting]) {
            $before[$key] = self::value($setting);
            if (empty($setting->plugin)) {
                $memory[$setting->name] = property_exists($CFG, $setting->name) ? [$CFG->{$setting->name}] : [];
            }
        }
        $transaction = $DB->start_delegated_transaction();
        $undo = new \moodle_exception('error_confignothing', 'local_mcpconnector');
        try {
            foreach ($targets as $key => [$setting, $input]) {
                $error = $setting->write_setting($input);
                if ($error !== '') {
                    $errors[] = $key . ': ' . trim(strip_tags((string) $error));
                } else {
                    $wanted[$key] = self::value($setting);
                }
            }
            throw $undo;
        } catch (\moodle_exception $e) {
            if ($e !== $undo) {
                throw $e;
            }
            try {
                $transaction->rollback($undo);
            } catch (\moodle_exception $ignored) {
                // The rollback rethrows it.
                unset($ignored);
            }
        }
        foreach ($memory as $name => $original) {
            if ($original) {
                $CFG->$name = $original[0];
            } else {
                unset($CFG->$name);
            }
        }
        \cache_helper::invalidate_by_definition('core', 'config', [], array_unique(array_map(
            fn($target) => empty($target[0]->plugin) ? 'core' : $target[0]->plugin,
            $targets
        )));
        if ($errors) {
            reject::because('error_configinvalid', implode('; ', $errors));
        }

        $warnings = [];
        if (!$validateonly) {
            $formdata = [];
            foreach ($targets as [$setting, $input]) {
                $fullname = $setting->get_full_name();
                $formdata[$fullname] = $input;
                // Keep the setting's flags (advanced, locked) as they are.
                $flags = \Closure::bind(function () {
                    return $this->flags ?? [];
                }, $setting, \admin_setting::class)();
                foreach ($flags as $flag) {
                    if ($flag->is_enabled()) {
                        $formdata[$fullname . '_' . $flag->get_shortname()] = (int) $setting->get_setting_flag_value($flag);
                    }
                }
            }
            admin_write_settings($formdata);
            $root = admin_get_root();
            if (!empty($root->errors)) {
                $messages = [];
                foreach ($root->errors as $fullname => $error) {
                    $messages[] = $fullname . ': ' . trim(strip_tags((string) $error->error));
                }
                reject::because('error_configinvalid', implode('; ', $messages));
            }
            $index = self::index();
            foreach (array_keys($targets) as $key) {
                $wanted[$key] = self::value($index[$key]['setting']);
            }
        }

        $changes = [];
        foreach ($targets as $key => [$setting]) {
            if ($before[$key] != $wanted[$key]) {
                $changes[] = [
                    'name' => $key,
                    'label' => trim(strip_tags((string) $setting->visiblename)),
                    'before' => json_encode($before[$key]),
                    'after' => json_encode($wanted[$key]),
                ];
            }
        }
        return ['changes' => $changes, 'warnings' => $warnings];
    }
}
