<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Actions;

use Illuminate\Http\Response;
use Statamic\Actions\Action;
use Statamic\Entries\Entry;
use Statamic\Sites\Site as SiteObject;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorDirectory;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorPage;
use UAMSWeb\Aether\CampusWayfinding\Anchors\QrCode;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

/**
 * The Control Panel action that downloads a QR code start point's code, as
 * SVG or PNG at a chosen size, with the place's name printed under it.
 *
 * It is offered on one anchor at a time, once the anchor has its code and the
 * code pages are turned on. The image holds the page's full address and
 * nothing more.
 */
final class DownloadAnchorQrCode extends Action
{
    /**
     * The handle Statamic knows the action by.
     *
     * @var string
     */
    protected static $handle = 'download_anchor_qr_code';

    /**
     * The icon shown beside the action.
     *
     * @var string
     */
    protected $icon = 'download';

    /**
     * The options the person chooses before the download.
     *
     * @var array<string, array<string, mixed>>
     */
    protected $fields = [
        'format' => [
            'type' => 'button_group',
            'display' => 'Format',
            'instructions' => 'SVG prints sharply at any size; PNG suits tools that do not take SVG.',
            'options' => ['svg' => 'SVG', 'png' => 'PNG'],
            'default' => 'svg',
        ],
        'size' => [
            'type' => 'integer',
            'display' => 'Size (pixels)',
            'instructions' => 'The width of the code, from 128 to 2400. The name is printed in a band under it.',
            'default' => QrCode::DEFAULT_SIZE,
            'min' => QrCode::MIN_SIZE,
            'max' => QrCode::MAX_SIZE,
        ],
    ];

    /**
     * The action's name in the Control Panel.
     */
    #[\Override]
    public static function title(): string
    {
        return 'Download QR code';
    }

    /**
     * Offer the action on an anchor with a code, when the code pages are on.
     *
     * @param  mixed  $item  The item the action could run on.
     */
    #[\Override]
    public function visibleTo($item): bool
    {
        return $item instanceof Entry
            && $item->collectionHandle() === AnchorDirectory::COLLECTION
            && self::code($item) !== null
            && AnchorPage::prefix() !== null;
    }

    /**
     * Offer it on one anchor at a time.
     *
     * @param  mixed  $items  The items selected.
     */
    #[\Override]
    public function visibleToBulk($items): bool
    {
        return false;
    }

    /**
     * Let anyone who can view the anchor download its code.
     *
     * @param  mixed  $user  The signed-in user.
     * @param  mixed  $item  The anchor.
     */
    #[\Override]
    public function authorize($user, $item): bool
    {
        return is_object($user) && method_exists($user, 'can') && $user->can('view', $item) === true;
    }

    /**
     * Answer with the image file.
     *
     * @param  mixed  $items  The anchor, as a collection of one.
     * @param  mixed  $values  The format and size chosen.
     */
    #[\Override]
    public function download($items, $values): Response|false
    {
        // Read the one anchor and its address
        $entry = null;
        foreach (is_iterable($items) ? $items : [] as $item) {
            $entry = $item;

            break;
        }
        $code = $entry instanceof Entry ? self::code($entry) : null;
        $site = $entry instanceof Entry ? $entry->site() : null;
        $url = $code === null ? null : AnchorPage::url($code, $site instanceof SiteObject ? $site : null);
        if (! $entry instanceof Entry || $code === null || $url === null) {
            return false;
        }

        // Name the code by its place, then draw it in the format and size chosen
        $placeId = PlaceDirectory::reference($entry->value('place'));
        $found = $placeId === null ? null : app(PlaceDirectory::class)->find($placeId);
        $name = $found['place']->title ?? (is_string($entry->value('title')) ? $entry->value('title') : $code);
        $format = is_array($values) && ($values['format'] ?? null) === 'png' ? 'png' : 'svg';
        $size = is_array($values) && is_numeric($values['size'] ?? null) ? (int) $values['size'] : QrCode::DEFAULT_SIZE;
        $body = $format === 'png' ? QrCode::png($url, $name, $size) : QrCode::svg($url, $name, $size);

        return new Response($body, 200, [
            'Content-Type' => $format === 'png' ? 'image/png' : 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="qr-'.$code.'.'.$format.'"',
        ]);
    }

    /**
     * An anchor's code, or null when it has none yet.
     *
     * @param  Entry  $entry  The anchor.
     */
    private static function code(Entry $entry): ?string
    {
        $code = $entry->value('code');

        return is_string($code) && trim($code) !== '' ? trim($code) : null;
    }
}
