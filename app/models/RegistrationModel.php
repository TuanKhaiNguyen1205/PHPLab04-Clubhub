<?php
declare(strict_types=1);

final class RegistrationModel extends Model
{
    protected static string $table = 'registrations';

    /**
     * Đăng ký trong MỘT transaction. Khoá dòng sự kiện (FOR UPDATE) để hai người
     * bấm cùng lúc không thể cùng lấy chỗ cuối cùng.
     * @throws DomainException thông báo nghiệp vụ cho người dùng
     */

 // TODO-06: đăng ký trong MỘT transaction (quy tắc G01, G02):
        //   1. $this->db->beginTransaction();
        //   2. SELECT * FROM events WHERE id = ? FOR UPDATE   → không có: DomainException('Sự kiện không tồn tại.')
        //   3. Đếm số đăng ký hiện tại, gán vào $row['registered'], tạo Event::fromRow($row)
        //   4. Lần lượt ném DomainException nếu:
        //        đã diễn ra  → 'Sự kiện đã diễn ra, không thể đăng ký.'
        //        hết chỗ     → 'Sự kiện đã hết chỗ.'
        //        đã đăng ký  → 'Bạn đã đăng ký sự kiện này rồi.'
        //        vé không áp dụng ($pricing->isAvailable) → 'Loại vé "<label>" không áp dụng cho sự kiện này.'
        //   5. INSERT registrations (event_id, user_id, pricing, price_paid) với price_paid = $pricing->price($event)
        //   6. commit và trả id mới; mọi lỗi: rollBack() rồi throw lại (try/catch Throwable).
    public function register(int $eventId, int $userId, TicketPricing $pricing): int
    {
        $this->db->beginTransaction();

        try {
            // 1. Khoá dòng sự kiện
            $stmt = $this->db->prepare(
                'SELECT * FROM events
                 WHERE id = ?
                 FOR UPDATE'
            );

            $stmt->execute([$eventId]);
            $row = $stmt->fetch();

            if (!$row) {
                throw new DomainException('Sự kiện không tồn tại.');
            }

            // 2. Đếm số người đã đăng ký
            $row['registered'] = $this->countFor($eventId);

            $event = Event::fromRow($row);

            // 3. Kiểm tra các quy tắc nghiệp vụ
            if ($event->hasStarted()) {
                throw new DomainException('Sự kiện đã diễn ra, không thể đăng ký.');
            }

            if ($event->isFull()) {
                throw new DomainException('Sự kiện đã hết chỗ.');
            }

            if ($this->findFor($eventId, $userId) !== null) {
                throw new DomainException('Bạn đã đăng ký sự kiện này rồi.');
            }

            if (!$pricing->isAvailable($event)) {
                throw new DomainException('Loại vé "' . $pricing->label(). '" không áp dụng cho sự kiện này.');
            }

            // 4. Tính giá và lưu đăng ký
            $stmt = $this->db->prepare('INSERT INTO registrations (event_id, user_id, pricing, price_paid) VALUES (?, ?, ?, ?)');
            $stmt->execute([$eventId, $userId, $pricing->code(), $pricing->price($event),]);
            $id = (int)$this->db->lastInsertId();

            // 5. Xác nhận transaction
            $this->db->commit();
            return $id;

        } catch (Throwable $ex) {
        // 6. Hoàn tác khi xảy ra lỗi
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $ex;
        }
       
    }

    /** Lượt đăng ký kèm thông tin sự kiện. */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, e.title, e.start_at FROM registrations r JOIN events e ON e.id = r.event_id WHERE r.id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function listFor(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, e.title, e.start_at, e.location FROM registrations r
             JOIN events e ON e.id = r.event_id WHERE r.user_id = ? ORDER BY e.start_at DESC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** Sự kiện này user đã đăng ký chưa? Trả về dòng đăng ký hoặc null. */
    public function findFor(int $eventId, int $userId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM registrations WHERE event_id = ? AND user_id = ?');
        $stmt->execute([$eventId, $userId]);
        return $stmt->fetch() ?: null;
    }

    public function countFor(int $eventId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM registrations WHERE event_id = ?');
        $stmt->execute([$eventId]);
        return (int)$stmt->fetchColumn();
    }
}
