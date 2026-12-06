<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, DB};

/** Employee document storage. Files live outside the web root under random names; MIME type is sniffed, not trusted. */
final class DocumentService
{
    public const MAX_BYTES = 5_000_000;
    /** detected MIME => allowed extensions */
    public const ALLOWED = [
        'application/pdf' => ['pdf'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
    ];

    public static function dir(): string
    {
        return dirname(__DIR__, 2) . '/storage/uploads';
    }

    /**
     * @param callable|null $mover (tmp, dest): bool - defaults to move_uploaded_file; tests inject copy()
     * @return array{id?:int,error?:string}
     */
    public static function store(int $employeeId, string $title, array $file, ?int $userId, ?callable $mover = null): array
    {
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 120) {
            return ['error' => 'Give the document a title (max 120 characters).'];
        }
        $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            return ['error' => 'The file exceeds the server upload limit.'];
        }
        if ($code !== UPLOAD_ERR_OK || !is_file($file['tmp_name'] ?? '')) {
            return ['error' => 'No file was uploaded.'];
        }
        if (filesize($file['tmp_name']) > self::MAX_BYTES) {
            return ['error' => 'File is larger than ' . (self::MAX_BYTES / 1_000_000) . ' MB.'];
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        // docx is a zip: finfo may report it as zip, so accept zip only when the extension is docx
        if ($mime === 'application/zip' && $ext === 'docx') {
            $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        }
        if (!isset(self::ALLOWED[$mime]) || !in_array($ext, self::ALLOWED[$mime], true)) {
            return ['error' => 'Only PDF, JPG, PNG and DOCX files are allowed (and the content must match the extension).'];
        }
        $stored = bin2hex(random_bytes(16));
        $mover ??= 'move_uploaded_file';
        if (!is_dir(self::dir())) {
            mkdir(self::dir(), 0775, true);
        }
        if (!$mover($file['tmp_name'], self::dir() . '/' . $stored)) {
            return ['error' => 'Could not save the file.'];
        }
        $safeName = preg_replace('/[^\w.\- ]+/u', '_', basename((string) $file['name']));
        $id = DB::insert('employee_documents', [
            'employee_id' => $employeeId, 'title' => $title, 'stored_name' => $stored, 'original_name' => mb_substr($safeName, 0, 200),
            'mime' => $mime, 'size' => filesize(self::dir() . '/' . $stored), 'uploaded_by' => $userId,
        ]);
        Audit::log('upload', 'employee_document', $id, ['employee_id' => $employeeId, 'mime' => $mime]);
        return ['id' => $id];
    }

    public static function delete(int $id): bool
    {
        $d = DB::one('SELECT * FROM employee_documents WHERE id=?', [$id]);
        if (!$d) {
            return false;
        }
        DB::run('DELETE FROM employee_documents WHERE id=?', [$id]);
        $path = self::dir() . '/' . $d['stored_name'];
        if (preg_match('/^[a-f0-9]{32}$/', $d['stored_name']) && is_file($path)) {
            unlink($path);
        }
        Audit::log('delete', 'employee_document', $id, ['employee_id' => (int) $d['employee_id']]);
        return true;
    }
}
