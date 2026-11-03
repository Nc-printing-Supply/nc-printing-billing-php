<?php
declare(strict_types=1);

const MAX_IMAGE_BYTES = 1_500_000;
const MAX_THUMB_BYTES = 200_000;
const MAX_TXN_IMAGES = 6;

/** Decode a data URL and check the bytes really are the image type it claims. */
function decode_image_data_url(string $dataUrl, int $max, string $label): array
{
    if (!preg_match('#^data:(image/(?:jpeg|png|webp));base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) throw new AppError("$label: รองรับเฉพาะไฟล์ JPG, PNG หรือ WEBP", 422);
    $buf = base64_decode($m[2], true);
    if ($buf === false || $buf === '') throw new AppError("$label: ไฟล์ว่างเปล่า", 422);
    if (strlen($buf) > $max) throw new AppError("$label: ไฟล์ใหญ่เกินไป (ไม่เกิน " . round($max / 1000) . ' KB หลังย่อ)', 422);
    $mime = $m[1];
    $ok = ($mime === 'image/jpeg' && str_starts_with($buf, "\xFF\xD8\xFF"))
        || ($mime === 'image/png' && str_starts_with($buf, "\x89PNG\r\n\x1A\n"))
        || ($mime === 'image/webp' && substr($buf, 0, 4) === 'RIFF' && substr($buf, 8, 4) === 'WEBP');
    if (!$ok || @getimagesizefromstring($buf) === false) throw new AppError("$label: เนื้อไฟล์ไม่ใช่รูปภาพที่ถูกต้อง", 422);
    return [$mime, $buf];
}

function image_dir(): string
{
    $dir = STORAGE_ROOT . '/images';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new AppError('สร้างโฟลเดอร์เก็บรูปไม่ได้ กรุณาตรวจสอบสิทธิ์โฟลเดอร์ storage', 500);
    return $dir;
}

function save_image(array $in, int $userId): array
{
    [$mime, $full] = decode_image_data_url((string)($in['data_url'] ?? ''), MAX_IMAGE_BYTES, 'รูปภาพ');
    [, $thumb] = decode_image_data_url((string)($in['thumb_data_url'] ?? ''), MAX_THUMB_BYTES, 'รูปย่อ');
    $w = (int)($in['width'] ?? 0);
    $h = (int)($in['height'] ?? 0);
    if ($w <= 0 || $w > 4000 || $h <= 0 || $h > 4000) throw new AppError('ขนาดรูปภาพไม่ถูกต้อง', 422);
    // uploads never attached to anything (form closed without saving) are cleared after a day
    foreach (all('SELECT i.id FROM images i WHERE i.created_at < NOW() - INTERVAL 1 DAY
                  AND NOT EXISTS (SELECT 1 FROM products p WHERE p.image_id = i.id) AND NOT EXISTS (SELECT 1 FROM stock_txn_images s WHERE s.image_id = i.id) LIMIT 50') as $r)
        delete_image_if_unused((int)$r['id']);
    $name = bin2hex(random_bytes(12));
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
    $dir = image_dir();
    if (file_put_contents("$dir/$name.$ext", $full) === false || file_put_contents("$dir/{$name}_t.jpg", $thumb) === false)
        throw new AppError('บันทึกไฟล์รูปไม่ได้ กรุณาตรวจสอบพื้นที่และสิทธิ์โฟลเดอร์ storage', 500);
    q('INSERT INTO images (mime, file, width, height, bytes, created_by) VALUES (?,?,?,?,?,?)', [$mime, "$name.$ext", $w, $h, strlen($full), $userId]);
    return ['id' => last_id(), 'width' => $w, 'height' => $h];
}

function image_path(int $id, bool $thumb): ?array
{
    $r = one('SELECT mime, file FROM images WHERE id = ?', [$id]);
    if (!$r) return null;
    $file = $thumb ? preg_replace('/\.\w+$/', '_t.jpg', $r['file']) : $r['file'];
    return ['path' => STORAGE_ROOT . '/images/' . basename($file), 'mime' => $thumb ? 'image/jpeg' : $r['mime']];
}

function assert_images_exist(array $ids): void
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) return;
    if ((int)scalar('SELECT COUNT(*) FROM images WHERE id IN (' . in_list($ids) . ')', $ids) !== count($ids)) throw new AppError('ไม่พบรูปภาพที่อัปโหลด กรุณาอัปโหลดใหม่', 422);
}

/** Remove an image (row and files) once nothing refers to it any more. */
function delete_image_if_unused(int $id): void
{
    if (scalar('SELECT 1 FROM products WHERE image_id = ? UNION SELECT 1 FROM stock_txn_images WHERE image_id = ? LIMIT 1', [$id, $id])) return;
    $r = one('SELECT file FROM images WHERE id = ?', [$id]);
    if (!$r) return;
    q('DELETE FROM images WHERE id = ?', [$id]);
    $dir = STORAGE_ROOT . '/images/';
    @unlink($dir . basename($r['file']));
    @unlink($dir . basename(preg_replace('/\.\w+$/', '_t.jpg', $r['file'])));
}
