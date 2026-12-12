<?php

declare(strict_types=1);

namespace WonderWp\Component\Panel\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WonderWp\Component\Panel\PostFieldPanel\PostFieldPanel;

/**
 * Characterization + security tests for PostFieldPanel::formatFromDb() (PANEL-002, D3).
 *
 * The data provider below is built from real values sampled, read-only, from two
 * production-like local sites (technilum, ensante) on 2026-12-12 — see
 * audits/panel.md (PANEL-002) and audits/panel.doc-notes.md (D3) for the full write-up.
 * It exists to prove two things at once, with real data instead of only synthetic cases:
 *   1. The PANEL-002 fix (unserialize($value, ['allowed_classes' => false])) does not change
 *      the result for ANY legitimate value found in production — no silent data loss.
 *   2. A crafted serialized object is neutralized by the fix (and is NOT neutralized today,
 *      on the current, unfixed code — see testMaliciousObjectIsInstantiatedByCurrentCode()
 *      and testMaliciousObjectIsNeutralizedAfterFix(), the "rouge avant vert" pair).
 */
final class PostFieldPanelFormatTest extends TestCase
{
    #[DataProvider('realAndEdgeCaseValues')]
    public function testFormatFromDbIsUnchangedForLegitimateValues(string $label, $raw, $expected): void
    {
        $this->assertSame(
            $this->debugExport($expected),
            $this->debugExport(PostFieldPanel::formatFromDb($raw)),
            "formatFromDb() changed its result for a legitimate value ($label) — this would be a silent data loss on real sites."
        );
    }

    /**
     * Every "raw" value below is what PostFieldPanel::formatFromDb() actually receives in
     * production: the real stored value AFTER WordPress's own get_post_meta()/maybe_unserialize()
     * has already run once (verified: a raw DB column value like
     * 's:40:"a:1:{s:7:"classes";s:12:"landing-page";}";' is unwrapped by WordPress itself
     * before this package ever sees it, yielding the plain 'a:1:{s:7:"classes";...}' string
     * used here — confirmed on 2026-12-12 by calling the real maybe_unserialize() against the
     * raw column values sampled from technilum/ensante). Feeding the raw column value directly
     * to formatFromDb() in a test — skipping that step — silently tests the wrong thing.
     */
    public static function realAndEdgeCaseValues(): array
    {
        return [
            // --- Empty values ---
            'empty string' => ['empty string', '', ''],
            'null value' => ['null value', null, null],
            'empty array, single-serialized' => ['empty array, single-serialized', 'a:0:{}', []],
            'empty array (real, technilum/ensante, after WP unwrap)' => [
                'empty array', 'a:0:{}', [],
            ],
            'empty JSON object (real, ensante seopanel)' => [
                'empty JSON object', '{"title":"","desc":"","classes":"","jsclass":""}',
                ['title' => '', 'desc' => '', 'classes' => '', 'jsclass' => ''],
            ],

            // --- Non-empty scalar values (real) ---
            'checkbox literal "on"' => ['checkbox literal "on"', 'on', 1],
            'locale code fr_FR (real, technilum news_locale)' => ['locale fr_FR', 'fr_FR', 'fr_FR'],
            'locale code en_IE (real, technilum news_locale)' => ['locale en_IE', 'en_IE', 'en_IE'],
            'media URL (real, technilum news_list_img)' => [
                'media URL',
                'https://technilum.ddev.site/app/uploads/2025/01/retrospective-2024.jpg',
                'https://technilum.ddev.site/app/uploads/2025/01/retrospective-2024.jpg',
            ],
            'plain non-serialized text' => ['plain text', 'Offre spéciale', 'Offre spéciale'],

            // --- Serialized array values (real, legacy 1.x panel storage) ---
            // Raw DB column for this one: s:40:"a:1:{s:7:"classes";s:12:"landing-page";}";
            'seopanel, classes only (real, ensante)' => [
                'seopanel classes only',
                'a:1:{s:7:"classes";s:12:"landing-page";}',
                ['classes' => 'landing-page'],
            ],
            // Raw DB column: s:167:"a:4:{s:5:"title";...}";
            'seopanel, 4 fields (real, ensante, synthetic lorem content)' => [
                'seopanel 4 fields',
                'a:4:{s:5:"title";s:19:"Optio ex exercitati";s:4:"desc";s:20:"Sint aperiam praesen";s:7:"classes";s:20:"Ad mollit excepteur ";s:7:"jsclass";s:19:"Explicabo Sed sint ";}',
                ['title' => 'Optio ex exercitati', 'desc' => 'Sint aperiam praesen', 'classes' => 'Ad mollit excepteur ', 'jsclass' => 'Explicabo Sed sint '],
            ],
            // Raw DB column: s:255:"a:2:{s:5:"title";...}";
            'seopanel title+desc (real, technilum)' => [
                'seopanel title+desc',
                'a:2:{s:5:"title";s:26:"eXtimity, by Roger Narboni";s:4:"desc";s:183:"Connected urban outdoor lighting: Inspired by the endless possibilities Smart-In-Site offers, Lighting designer Roger Narboni and Technilum developped eXtimity, for exterior intimity.";}',
                ['title' => 'eXtimity, by Roger Narboni', 'desc' => 'Connected urban outdoor lighting: Inspired by the endless possibilities Smart-In-Site offers, Lighting designer Roger Narboni and Technilum developped eXtimity, for exterior intimity.'],
            ],
            // Raw DB column: s:241:"a:2:{s:5:"title";...}"; (byte-exact hex2bin of the real row)
            'seopanel with real accented French text (real, technilum, byte-exact)' => [
                'seopanel accents fr',
                hex2bin('613a323a7b733a353a227469746c65223b733a33353a22546563686e696c756d20d780204372c3a96174696f6e2064652076616c657572287329223b733a343a2264657363223b733a3136303a22436f6e6365707465757220657420666162726963616e74206465206d6f62696c6965722075726261696e2064e28099c3a9636c61697261676520656e20616c756d696e69756d2064657075697320313937312c20546563686e696c756dc2ae2061786520736f6e207472617661696c20737572206c61206372c3a9617469766974c3a92c206ce28099696e6e6f766174696f6e2c206c652064657369676e2e20223b7d'),
                ['title' => 'Technilum ׀ Création de valeur(s)', 'desc' => 'Concepteur et fabricant de mobilier urbain d’éclairage en aluminium depuis 1971, Technilum® axe son travail sur la créativité, l’innovation, le design. '],
            ],
            // Raw DB column: a:1:{s:5:"fr_FR";s:3:"108";} (not double-wrapped: WP only wraps a
            // string value that already looks serialized; this one was an array, serialized once)
            'hreflangpanel, raw single-serialized (real, technilum)' => [
                'hreflang raw serial', 'a:1:{s:5:"fr_FR";s:3:"108";}', ['fr_FR' => '108'],
            ],
            // Raw DB column: s:28:"a:1:{s:5:"en_IE";s:3:"134";}";
            'hreflangpanel, double-serialized (real, technilum)' => [
                'hreflang double-ser', 'a:1:{s:5:"en_IE";s:3:"134";}', ['en_IE' => '134'],
            ],
            'hreflangpanel, integer value instead of string (real, technilum)' => [
                'hreflang int value', 'a:1:{s:5:"fr_FR";i:104;}', ['fr_FR' => 104],
            ],

            // --- JSON values (current format) ---
            'seopanel JSON with a class set (real, ensante)' => [
                'seopanel JSON w/class',
                '{"title":"","desc":"","classes":"has-cta-content","jsclass":""}',
                ['title' => '', 'desc' => '', 'classes' => 'has-cta-content', 'jsclass' => ''],
            ],
            'hreflangpanel JSON (real, technilum)' => [
                'hreflang JSON', '{"en_IE":0}', ['en_IE' => 0],
            ],

            // --- Additional real values, sampled 2026-12-12 from OT_cap, pinklady2020, faf2020 ---
            // Pre-existing bug (PANEL-005's neighbourhood): these \uXXXX escapes are stored
            // WITHOUT their backslash ("beru00fchmter" literally, in the DB column) — but
            // formatFromDb() already self-heals this on every read: its preg_replace step
            // re-inserts the missing backslash before any bare "uXXXX" sequence, so json_decode()
            // DOES turn it into "ü" (confirmed empirically against the real, unfixed code, not
            // assumed). This case exists to pin that self-healing behaviour down — it must
            // survive PANEL-002's fix unchanged, since it comes from the *same* code path.
            'seopanel JSON, pre-existing missing-backslash unicode escapes, self-healed on read (real, OT_cap, German)' => [
                'seopanel missing-backslash unicode DE',
                '{"title":"Begib dich auf die Spuren beru00fchmter Persu00f6nlichkeiten aus Agde, Pu00e9zenas und der Umgebung.","desc":"","classes":"","jsclass":""}',
                ['title' => 'Begib dich auf die Spuren berühmter Persönlichkeiten aus Agde, Pézenas und der Umgebung.', 'desc' => '', 'classes' => '', 'jsclass' => ''],
            ],
            'hreflangpanel, 12 locales, mixed int/string values incl. a short string id (real, pinklady2020)' => [
                'hreflang mixed int/string',
                'a:12:{s:5:"en_GB";i:35242;s:5:"es_ES";i:35510;s:5:"it_IT";i:35514;s:5:"de_DE";i:35518;s:5:"nl_NL";i:35523;s:5:"da_DK";i:35528;s:5:"nb_NO";i:35537;s:5:"sv_SE";i:35539;s:5:"pt_PT";i:35541;s:5:"he_IL";i:36501;s:5:"fr_BE";i:36831;s:5:"nl_BE";s:5:"36886";}',
                ['en_GB' => 35242, 'es_ES' => 35510, 'it_IT' => 35514, 'de_DE' => 35518, 'nl_NL' => 35523, 'da_DK' => 35528, 'nb_NO' => 35537, 'sv_SE' => 35539, 'pt_PT' => 35541, 'he_IL' => 36501, 'fr_BE' => 36831, 'nl_BE' => '36886'],
            ],
            'hreflangpanel, 2-character locale key "el" alone (real, pinklady2020)' => [
                'hreflang short locale key', 'a:1:{s:2:"el";s:5:"26077";}', ['el' => '26077'],
            ],
            'filterheaderpanel, string value containing brackets/quotes/equals (real, OT_cap)' => [
                'filterheaderpanel shortcode',
                'a:1:{s:22:"entry_header_shortcode";s:112:"[side-fixed-container is-collapsible=\'true\'][wwpmodule slug=\'otca-univers\'  vue=\'filter\'][/side-fixed-container]";}',
                ['entry_header_shortcode' => "[side-fixed-container is-collapsible='true'][wwpmodule slug='otca-univers'  vue='filter'][/side-fixed-container]"],
            ],
            'seopanel, partial legacy shape with only a "title" key (real, faf2020)' => [
                'seopanel title-only partial shape',
                'a:1:{s:5:"title";s:57:"Ludovic, chercheur malvoyant. Éducation / Petite enfance";}',
                ['title' => 'Ludovic, chercheur malvoyant. Éducation / Petite enfance'],
            ],
            'seopanel JSON with an apostrophe in the title (real, faf2020)' => [
                'seopanel JSON apostrophe',
                '{"title":"Olivier, navigateur malvoyant. Culture / Sport / Loisirs.","desc":"","classes":"","jsclass":""}',
                ['title' => 'Olivier, navigateur malvoyant. Culture / Sport / Loisirs.', 'desc' => '', 'classes' => '', 'jsclass' => ''],
            ],
        ];
    }

    /**
     * Characterizes TODAY's vulnerable behavior (PANEL-002): a crafted serialized object is
     * fully instantiated, and its __wakeup() runs. This test documents the vulnerability and
     * is expected to keep passing even after the fix (the fix changes formatFromDb(), not this
     * assertion about the raw unserialize() primitive) — it is not itself the regression guard;
     * testMaliciousObjectIsNeutralizedAfterFix() below is.
     */
    public function testMaliciousObjectIsInstantiatedByCurrentUnserialize(): void
    {
        $raw = serialize(new PanelFormatTestPocPayload());

        // This is deliberately the *current* unserialize() call (no allowed_classes guard),
        // exactly as formatFromDb() does it today — reproduced here, not called on the
        // already-fixed PostFieldPanel, so this test keeps documenting the "before" state.
        $this->assertTrue(\is_serialized($raw));
        $result = unserialize($raw);

        $this->assertInstanceOf(PanelFormatTestPocPayload::class, $result, 'Expected the current (unfixed) unserialize() to instantiate the payload class.');
        $this->assertTrue(PanelFormatTestPocPayload::$wakeupRan, '__wakeup() should have run on the current, unfixed code path — this is PANEL-002.');
    }

    /**
     * The actual regression guard for PANEL-002, to turn green once the correction applies
     * `unserialize($value, ['allowed_classes' => false])` in formatFromDb(). Red today.
     */
    public function testMaliciousObjectIsNeutralizedAfterFix(): void
    {
        PanelFormatTestPocPayload::$wakeupRan = false;
        $raw = serialize(new PanelFormatTestPocPayload());

        $result = PostFieldPanel::formatFromDb($raw);

        $this->assertNotInstanceOf(
            PanelFormatTestPocPayload::class,
            $result,
            'formatFromDb() must never instantiate an arbitrary object from stored data (PANEL-002). ' .
            'This test is expected to fail until the correction applies allowed_classes => false.'
        );
        $this->assertFalse(
            PanelFormatTestPocPayload::$wakeupRan,
            '__wakeup() must never run on data read from a post meta written by a Contributor (PANEL-002).'
        );
    }

    /**
     * Same attack, but the malicious object is nested inside an array shaped like a real
     * panel value (e.g. hreflangpanel's locale => value map) — the realistic attack shape,
     * since an attacker posing as a legitimate field value would mimic the expected structure.
     */
    public function testMaliciousObjectNestedInArrayIsNeutralizedAfterFix(): void
    {
        PanelFormatTestPocPayload::$wakeupRan = false;
        $raw = serialize(['fr_FR' => new PanelFormatTestPocPayload()]);

        $result = PostFieldPanel::formatFromDb($raw);

        $this->assertIsArray($result);
        $this->assertNotInstanceOf(PanelFormatTestPocPayload::class, $result['fr_FR'] ?? null);
        $this->assertFalse(PanelFormatTestPocPayload::$wakeupRan, '__wakeup() must not run even when the object is nested inside a legitimately-shaped array.');
    }

    /**
     * PANEL-005: formatToDb() used to strip backslashes unconditionally ("because request adds
     * a /" -- true under the old WordPress contract, false under R5's unslashed request). A
     * literal backslash typed by the user (a Windows path, a regex) must now survive.
     */
    public function testFormatToDbKeepsALiteralBackslash(): void
    {
        $this->assertSame('C:\\temp', PostFieldPanel::formatToDb('C:\\temp'));
    }

    /**
     * Full round trip through the real WordPress contract: formatToDb() encodes, the caller
     * wp_slash()es before add_post_meta() (which itself calls wp_unslash()), and formatFromDb()
     * decodes on the way back out. A value with a quote and an accented character must survive
     * unchanged -- option B (PANEL-005) explicitly does not migrate existing data, only the
     * write path changes.
     */
    public function testFormatToDbAndFormatFromDbRoundTripSurvivesQuotesAndAccents(): void
    {
        $original = ['a' => 'x"y', 'b' => 'é'];

        $stored   = \wp_unslash(\wp_slash(PostFieldPanel::formatToDb($original)));
        $result   = PostFieldPanel::formatFromDb($stored);

        $this->assertSame($original, $result);
    }

    /**
     * Option B (PANEL-005, Jeremy 12/12): no migration. The pre-existing self-healing of
     * \uXXXX escapes stored without their backslash (see the OT_cap/German case above) must
     * keep working exactly as before -- this fix touches only new writes, never existing reads.
     */
    public function testPreExistingUnicodeSelfHealingStillWorksAfterTheFix(): void
    {
        $storedWithoutBackslash = '{"title":"beru00fchmter"}';

        $this->assertSame(['title' => 'berühmter'], PostFieldPanel::formatFromDb($storedWithoutBackslash));
    }

    private function debugExport($value): string
    {
        return var_export($value, true);
    }
}

/**
 * Stand-in for an arbitrary class a real site might have loaded (plugin, theme, vendor
 * library) that a contributor's injected object could target. The real impact of PANEL-002
 * depends on which classes are actually loaded on a given site; this one is deliberately
 * harmless (it only flips a static flag) but proves the code path that would run real
 * side effects (logging to a file, making a request, deleting data…) on a vulnerable class.
 */
final class PanelFormatTestPocPayload
{
    public static bool $wakeupRan = false;
    public $marker = 'poc';

    public function __wakeup(): void
    {
        self::$wakeupRan = true;
    }
}
