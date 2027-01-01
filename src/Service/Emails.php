<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\Core\Database;
use DropSafe\Core\View;
use DropSafe\Integration\Mailer;

/** One template, many messages. Words live here so they can be read and changed in one place. */
final class Emails
{
    private const MARKETING = ['abandoned_cart'];

    public function __construct(
        private readonly Database $db,
        private readonly Mailer $mailer,
        private readonly View $view,
        private readonly Links $links,
    ) {
    }

    /** @param array<string,mixed> $order
     *  @param list<array<string,mixed>> $lines */
    public function send(string $template, array $order, array $lines): string
    {
        $email = (string) $order['email'];
        if ($email === '') {
            return 'skipped: no address';
        }
        $marketing = in_array($template, self::MARKETING, true);
        $stopped = $this->db->value('SELECT 1 FROM unsubscribes WHERE email_hash = ?', [self::hash($email)]);
        if ($marketing && (!$order['marketing_ok'] || $stopped)) {
            return 'skipped: no permission';
        }
        $first = strtok((string) $order['name'], ' ') ?: 'there';
        $track = $this->links->track((string) $order['public_id']);
        $review = $this->links->review((string) $order['public_id']);
        [$subject, $text, $label, $url] = match ($template) {
            'order_confirmed' => ['Your order is confirmed', 'We have your order and the stock is set aside for you. We will write again when it leaves our warehouse.', 'See your order', $track],
            'cod_verify' => ['Please confirm your order', 'Before we pack a cash on delivery order, we check that the address is right. Open the link and press confirm. We hold your items for 24 hours.', 'Confirm my order', $track],
            'payment_link' => ['Finish paying for your order', 'Here is your payment link. Once you pay, there is nothing left to do at the door. The link works for 24 hours.', 'Pay now', (string) $order['payment_link_url']],
            'shipped' => ['Your order is on its way', 'Your parcel has left our warehouse. Follow it with the link below.', 'Track my parcel', $track],
            'delivery_missed' => ['We missed you', 'The courier could not deliver your parcel. They will try again. If the address needs fixing, reply to this email today.', 'Track my parcel', $track],
            'review_request' => ['How is the bag?', 'You have had it for a little while now. Tell other buyers what is good and what is not. It takes a minute.', 'Write a review', $review],
            'cancelled' => ['Your order is cancelled', $order['gateway_payment_id'] ? 'We have started your full refund. Banks usually take 5 to 7 working days to show it.' : 'Nothing was charged, so there is nothing more to do.', 'Back to the shop', $this->links->base()],
            'abandoned_cart' => ['Your bag was not paid for', 'The hold on your items ended, so they are back on the shelf. If you still want them, they may still be there.', 'Look again', $this->links->base()],
            default => throw new \InvalidArgumentException("Unknown email: $template"),
        };
        $stop = $marketing ? $this->links->unsubscribe($email) : null;
        $html = $this->view->partial('email/message', compact('subject', 'first', 'text', 'label', 'url', 'order', 'lines', 'stop'));
        $this->mailer->send($email, $subject, $html, $stop);

        return 'sent';
    }

    /** The agent's morning note to the owner. */
    public function brief(string $to, string $text): void
    {
        $body = nl2br(View::e($text));
        $this->mailer->send($to, 'Shop check for ' . date('j M'), "<p>$body</p><p><a href=\"{$this->links->base()}/admin/agent\">Open the agent page</a></p>");
    }

    public function unsubscribe(string $email): void
    {
        $this->db->run('INSERT IGNORE INTO unsubscribes (email_hash) VALUES (?)', [self::hash($email)]);
    }

    private static function hash(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }
}
