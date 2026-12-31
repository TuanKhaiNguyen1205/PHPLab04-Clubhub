<?php
declare(strict_types=1);

/** Vé nhóm (giá cho 1 người khi đi theo nhóm CLB): giảm 10%, áp dụng cho sự kiện có từ 20 chỗ trở lên. */
final class GroupPricing implements TicketPricing
{
    public const MIN_CAPACITY = 20;

    public function code(): string
    {
        return 'group';
    }

    public function label(): string
    {
        return 'Vé nhóm CLB (−10%)';
    }

    // TODO-05c: áp dụng khi sự kiện có thu phí VÀ capacity >= MIN_CAPACITY.
    public function isAvailable(Event $event): bool
    {
        return $event->price() > 0
            && $event->capacity() >= self::MIN_CAPACITY;
    }

    // TODO-05d: giảm 10% (intdiv).
    public function price(Event $event): int
    {
        return intdiv($event->price() * 90, 100);
    }
}
