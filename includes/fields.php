<?php
// Kiểm tra dữ liệu form và ảnh tải lên. Được nạp từ bootstrap.php.
function required(array $data, string $key, int $max = 255): string
{
    $value = trim((string) ($data[$key] ?? ''));
    if ($value === '' || mb_strlen($value) > $max) {
        throw new InvalidArgumentException("Trường $key bắt buộc và tối đa $max ký tự.");
    }
    return $value;
}
function choice(array $data, string $key, array $allowed): string
{
    $v = required($data, $key);
    if (!in_array($v, $allowed, true)) {
        throw new InvalidArgumentException("Giá trị $key không hợp lệ.");
    }
    return $v;
}
function areaId(mixed $value): int
{
    if (!is_scalar($value) || !preg_match('/^[1-9][0-9]*$/', (string) $value)) {
        throw new InvalidArgumentException('Vui lòng chọn đúng một khu vực hoạt động.');
    }
    return (int) $value;
}
function coordinate(array $data, string $key, float $limit): float
{
    $value = $data[$key] ?? null;
    if (
        !is_scalar($value) ||
        !is_numeric($value) ||
        !is_finite((float) $value) ||
        abs((float) $value) > $limit
    ) {
        throw new InvalidArgumentException(
            ($key === 'latitude' ? 'Vĩ độ' : 'Kinh độ') .
                " phải là số trong khoảng -$limit đến $limit.",
        );
    }
    return round((float) $value, 7);
}
function dateValue(mixed $value): ?string
{
    if (!$value) {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);
    if (!$d || $d->format('Y-m-d') !== $value) {
        throw new InvalidArgumentException('Ngày không hợp lệ.');
    }
    return $value;
}
function imageUpload(string $field): ?string
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 3 * 1024 * 1024) {
        throw new InvalidArgumentException('Ảnh phải nhỏ hơn 3 MB.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || !getimagesize($f['tmp_name'])) {
        throw new InvalidArgumentException('Chỉ nhận ảnh JPG, PNG, WebP.');
    }
    $dir = dirname(__DIR__) . '/storage';
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    $name = bin2hex(random_bytes(20)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('Không lưu được ảnh.');
    }
    return $name;
}
