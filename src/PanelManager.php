<?php

namespace WonderWp\Component\Panel;

use WonderWp\Component\DependencyInjection\Container;
use WonderWp\Component\Form\Field\AbstractField;
use WonderWp\Component\Form\Field\CheckBoxesField;
use WonderWp\Component\Form\Field\EditorField;
use WonderWp\Component\Form\Field\FieldInterface;
use WonderWp\Component\Form\Field\SelectField;
use WonderWp\Component\Form\Field\TextAreaField;
use WonderWp\Component\Form\Form;
use WonderWp\Component\HttpFoundation\Request;
use WonderWp\Component\Panel\PostFieldPanel\PostFieldPanelInterface;
use WonderWp\Component\Sanitizer\Sanitizer;

class PanelManager
{
    /**
     * The list of panels
     * @var PostFieldPanelInterface[]
     */
    protected $panelList = [];

    /** @var bool */
    protected $protectedMetaFilterAdded = false;

    /**
     * Ajout d'un panneau d'administration à la page
     *
     * @param PostFieldPanelInterface $panel
     *
     * @return $this
     */
    public function registerPanel(PostFieldPanelInterface $panel)
    {
        //Ajout du panneau courant dans la liste du manager
        $panelList = $this->panelList;
        $id = $panel->getId();

        /** @var PostFieldPanelInterface $panel */
        $postTypes = $panel->getScreens();

        if (!empty($postTypes)) {
            foreach ($postTypes as $key => $postType) {
                if (function_exists('add_meta_box')) {
                    add_meta_box(
                        $panel->getId() . '_custombox',
                        $panel->getTitle(),
                        [$this, 'displayPanel'],
                        $postType,
                        $panel->getContext(),
                        $panel->getPriority(),
                        $panel->getCallbackArgs()
                    );
                }
            }
        }

        $panelList[$id] = $panel;
        $this->panelList = $panelList;

        if (!$this->protectedMetaFilterAdded && function_exists('add_filter')) {
            add_filter('is_protected_meta', [$this, 'protectPanelMetaKeys'], 10, 3);
            $this->protectedMetaFilterAdded = true;
        }

        return $this;
    }

    /**
     * Meta keys written by panels are owned by this package: they are hidden from the
     * Custom Fields box and cannot be added or edited through it (add_meta(), map_meta_cap()).
     *
     * @param bool $protected
     * @param string $metaKey
     * @param string $metaType
     *
     * @return bool
     */
    public function protectPanelMetaKeys($protected, $metaKey, $metaType)
    {
        if ($protected || $metaType !== 'post') {
            return $protected;
        }
        foreach ($this->panelList as $panel) {
            if ($metaKey === $panel->getId()) {
                return true;
            }
            foreach ((array) $panel->getFields() as $f) {
                /** @var AbstractField $f */
                if ($metaKey === $f->getName() || $metaKey === $this->composedIndex($f)) {
                    return true;
                }
            }
        }
        return $protected;
    }

    /**
     * Extracts the leading index of a composed field name, e.g. "hreflangpanel" for a field
     * whose input name is "hreflangpanel[en_IE]". Returns null for a field that isn't composed.
     *
     * @param AbstractField $f
     *
     * @return string|null
     */
    protected function composedIndex(AbstractField $f): ?string
    {
        $displayRules = $f->getDisplayRules();
        $dlName = $displayRules['inputAttributes']['name'] ?? null;
        if (empty($dlName) || !str_contains($dlName, '[')) {
            return null;
        }
        $dlName = explode('/', str_replace(['[', ']'], ['/', ''], $dlName));

        return count($dlName) > 1 ? reset($dlName) : null;
    }

    /**
     * Fields whose submitted value is legitimately an array.
     *
     * @param FieldInterface $f
     *
     * @return bool
     */
    protected function fieldAcceptsArray(FieldInterface $f): bool
    {
        if ($f instanceof CheckBoxesField) {
            return true;
        }
        $attrs = $f->getDisplayRules()['inputAttributes'] ?? [];

        return $f instanceof SelectField && !empty($attrs['multiple']);
    }

    /**
     * One rule per field type, instead of guessing from the value's shape (PANEL-004).
     * Text keeps the HTML encoding of Sanitizer::sanitizeText() until FORM-001 is fixed (SAN-004).
     *
     * @param FieldInterface $f
     * @param mixed $value
     *
     * @return mixed
     */
    protected function sanitizeFieldValue(FieldInterface $f, mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($v) => $this->sanitizeFieldValue($f, $v), $value);
        }
        if (!is_scalar($value)) {
            return null;
        }
        $value = (string) $value;
        if ($f instanceof EditorField) {
            return wp_kses_post($value);
        }
        if ($f instanceof TextAreaField) {
            return sanitize_textarea_field($value);
        }

        return Sanitizer::sanitizeText($value);
    }

    /**
     * Writes $value at $path inside $target, creating intermediate arrays as needed, without
     * disturbing sibling keys $target may already have. Used to keep only the sub-keys a panel
     * actually declares fields for under a composed index (PANEL-003), e.g. "en_IE" for a field
     * named "hreflangpanel[en_IE]" -- never the whole sub-array a request happened to send.
     *
     * @param mixed $target
     * @param string[] $path
     * @param mixed $value
     */
    protected function setComposedValue(&$target, array $path, $value): void
    {
        if (!is_array($target)) {
            $target = [];
        }
        $segment = array_shift($path);
        if ($segment === null) {
            return;
        }
        if (empty($path)) {
            $target[$segment] = $value;
            return;
        }
        $this->setComposedValue($target[$segment], $path, $value);
    }

    /**
     * @param $panelId
     *
     * @return PostFieldPanelInterface|null
     */
    public function getPanel($panelId)
    {
        return isset($this->panelList[$panelId]) ? $this->panelList[$panelId] : null;
    }

    /**
     * Affiche le contenu du panneau dans le panneau
     *
     * @param \WP_Post $post , le post en cours
     * @param array $context , toutes les données utiles
     *
     * @since 08/07/2011
     *
     */
    public function displayPanel(\WP_Post $post, $context)
    {
        $container = Container::getInstance();

        $panelid = str_replace('_custombox', '', $context['id']);
        $panel = $this->getPanel($panelid);

        if ($panel instanceof PostFieldPanelInterface) {
            $fields = $panel->getFields();
            if (!empty($fields)) {
                //On recupere les parametres et leur données sauvegardées
                $savedData = $panel::formatFromDb(get_post_meta($post->ID, $panelid, true));

                /** @var Form $form */
                $form = $container->offsetGet('wwp.form.form');
                foreach ($fields as $f) {
                    /** @var AbstractField $f */
                    $fname = $f->getName();

                    // Current per-field meta first (D3): on a site upgraded from the 1.x whole-panel
                    // storage, this is the value the current code actually writes and must read back.
                    $value = get_post_meta($post->ID, $fname, true);

                    //Check if the value is set in the legacy, whole-panel $savedData, by the field's name
                    if(empty($value)) {
                        $value = !empty($savedData[$fname]) ? $savedData[$fname] : null;
                    }

                    //Check if the value is set in $savedData with the panelid removed
                    if(empty($value)){
                        $shortfname = str_replace($panelid, '', $fname);
                        $value = !empty($savedData[$shortfname]) ? $savedData[$shortfname] : null;
                    }

                    // A default value given to the field in code is a fallback, used only when
                    // nothing was ever saved -- never a value that overrides a saved one (D3).
                    if (empty($value)) {
                        $value = $f->getValue();
                    }

                    $value = $panel::formatFromDb($value);

                    if ($value !== null) {
                        $f->setValue($value);
                    }

                    $form->addField($f);
                }
                $opts = [
                    'formStart' => [
                        'showFormTag' => 0,
                    ],
                    'formEnd' => [
                        'showSubmit'  => 0,
                        'showFormTag' => false,
                    ],
                ];
                // Proves that this panel was rendered for this post, by this user.
                wp_nonce_field(self::nonceAction($panelid, $post->ID), self::nonceName($panelid));
                echo $form->renderView($opts);
            }
        }
    }

    /**
     * True when $postId/$post is a real, non-autosave, non-revision post that the current user
     * can edit -- the one case where savePanels() is allowed to write anything (PANEL-001).
     * Extracted out of savePanels() so the guard reads on its own and can be unit-tested
     * directly, without going through the whole save flow.
     */
    protected function canSavePost(?\WP_Post $post, int $postId): bool
    {
        return $post instanceof \WP_Post
            && !(defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
            && !wp_is_post_autosave($postId)
            && !wp_is_post_revision($postId)
            && current_user_can('edit_post', $postId);
    }

    /**
     * Hook on save_post. Accepts the id/post WordPress passes when the caller declares them
     * (add_action('save_post', [$panelManager, 'savePanels'], 10, 2)), but also works when
     * called with no argument at all, like wonderwp-plugin-core's
     * WwpAdminChangerService::savePanels() does today: it then falls back to reading the id
     * from the request, exactly as before. Either way, the capability and nonce checks below
     * run against whichever id was actually resolved.
     *
     * @return int $postId
     * @since 08/07/2011
     */
    public function savePanels($postId = 0, $post = null)
    {
        $postId = (int) $postId;
        $data   = Request::getInstance()->request->all(); // no scalar getter: no BadRequestException
        if ($postId <= 0) {
            // Legacy call (no hook args): same id source as before (PANEL-006 covers the deprecation).
            $postId = (int) ($data['post_ID'] ?? Request::getInstance()->query->get('post_ID', 0));
        }
        $post = $post instanceof \WP_Post ? $post : get_post($postId);
        if (!$this->canSavePost($post, $postId)) {
            // Closes PANEL-001 either way: even when $postId still comes from the request
            // (legacy path), this check now runs on it. A Contributor-supplied id for someone
            // else's content is rejected here, whatever its source.
            return $postId;
        }
        $postType = $post->post_type; // real type, not the submitted one

        // OK, we're authenticated: we need to find and save the data
        $panelList = $this->panelList;
        if (!empty($panelList)) {

            $requestData = $data; // raw, unslashed (R5); each field is sanitized below, by type

            foreach ($panelList as $panel) {
                /** @var PostFieldPanelInterface $panel */

                if (!in_array($postType, (array) $panel->getScreens(), true)) {
                    continue;
                }

                $panelId = $panel->getId();
                $nonce   = $data[self::nonceName($panelId)] ?? null;
                if (!is_string($nonce) || !wp_verify_nonce($nonce, self::nonceAction($panelId, $postId))) {
                    // This panel was not submitted with this request (quick edit, REST, code): touch nothing.
                    continue;
                }

                $metakey = $panel->getId();
                $composedValues = [];

                $fields = $panel->getFields();
                if (!empty($fields)) {
                    foreach ($fields as $f) {
                        /** @var $f AbstractField */
                        if (!empty($f->getName())) {
                            $key = $f->getName();
                            delete_post_meta($postId, $key);
                            $val = null;
                            $raw = $requestData[$key] ?? null;
                            if (is_array($raw) && !$this->fieldAcceptsArray($f)) {
                                // A single-value field never stores a structure (PANEL-003): FormView
                                // would otherwise render it back as JSON inside value="...", whose
                                // quotes break out of the HTML attribute.
                                $raw = null;
                            }
                            if (!empty($raw)) {
                                $val = $panel::formatToDb($this->sanitizeFieldValue($f, $raw));
                            }
                            if (empty($val)) {
                                //check with the field display rules name
                                $displayRules = $f->getDisplayRules();
                                if (!empty($displayRules) && is_array($displayRules) && !empty($displayRules['inputAttributes']) && !empty($displayRules['inputAttributes']['name'])) {
                                    // $dlName looks like this : string(20) "hreflangpanel[en_IE]"
                                    $dlName = $displayRules['inputAttributes']['name'];
                                    //we need to transform this string to an array path to be able to check the value in the request data based on this path
                                    $dlName = str_replace(['[', ']'], ['/', ''], $dlName);
                                    $dlName = explode('/', $dlName);

                                    if (count($dlName) > 1) {
                                        //This is a composed array
                                        $composedIndex = reset($dlName);
                                        if(!isset($requestData[$composedIndex])){
                                            // There is no value for this composed index yet, no need to check the value in the request data
                                            continue;
                                        }
                                        //now we can check the value in the request data
                                        $current = $requestData;
                                        foreach ($dlName as $dl) {
                                            if (isset($current[$dl])) {
                                                $current = $current[$dl];
                                            } else {
                                                $current = null;
                                                break;
                                            }
                                        }
                                        if ($current !== null) {
                                            $current = $this->sanitizeFieldValue($f, $current);
                                            $val = $panel::formatToDb($current);
                                            // Only the sub-keys a field actually declares are kept under the
                                            // composed index (PANEL-003), not the whole submitted sub-array:
                                            // an extra key the request happened to send is dropped.
                                            $leafPath = array_slice($dlName, 1);
                                            $this->setComposedValue($composedValues[$composedIndex], $leafPath, $current);
                                        }
                                    } elseif(!empty($requestData[$key]) && (!is_array($requestData[$key]) || $this->fieldAcceptsArray($f))){
                                        $val = $panel::formatToDb($this->sanitizeFieldValue($f, $requestData[$key]));
                                    }
                                }
                            }
                            if (!empty($val)) {
                                //On MaJ la valeur individuelle, utile pour faire des query avec get_posts en utilisant les champs meta_key et meta_value.
                                add_post_meta($postId, $key, wp_slash($val));
                            }
                        }
                    }
                    if(!empty($composedValues)){
                        foreach($composedValues as $composedKey => $composedValue){
                            $composedValue = $panel::formatToDb($composedValue);
                            delete_post_meta($postId, $composedKey);
                            add_post_meta($postId, $composedKey, wp_slash($composedValue));
                        }
                    }
                }
            }
        }

        return $postId;
    }

    protected static function nonceAction(string $panelId, int $postId): string
    {
        return 'wwp_panel_save_' . $panelId . '_' . $postId;
    }

    protected static function nonceName(string $panelId): string
    {
        return '_wwp_panel_nonce_' . $panelId;
    }
}
