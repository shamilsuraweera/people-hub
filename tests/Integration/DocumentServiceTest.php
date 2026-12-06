<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Services\DocumentService;
use Tests\DbTestCase;

final class DocumentServiceTest extends DbTestCase
{
    private int $emp;
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->emp = DB::insert('employees', ['emp_no' => 'D' . uniqid(), 'first_name' => 'A', 'last_name' => 'B', 'email' => uniqid() . '@t.com', 'hire_date' => '2020-01-01', 'basic_salary' => 1]);
    }

    protected function tearDown(): void
    {
        foreach (DB::all('SELECT stored_name FROM employee_documents') as $r) {
            @unlink(DocumentService::dir() . '/' . $r['stored_name']);
        }
        foreach ($this->created as $f) { @unlink($f); }
        parent::tearDown();
    }

    private function upload(string $name, string $content, string $title = 'Doc'): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($tmp, $content);
        $this->created[] = $tmp;
        return DocumentService::store($this->emp, $title, ['name' => $name, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK], null, 'copy');
    }

    private const PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
    private const PNG = "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15\xc4\x89\x00\x00\x00\x00IEND\xaeB`\x82";

    public function testValidPdfAndPngAreStoredUnderRandomNamesOutsideWebRoot(): void
    {
        $r = $this->upload('Contract 2026.pdf', self::PDF);
        $this->assertArrayHasKey('id', $r, $r['error'] ?? '');
        $row = DB::one('SELECT * FROM employee_documents WHERE id=?', [$r['id']]);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $row['stored_name']);
        $this->assertSame('application/pdf', $row['mime']);
        $this->assertFileExists(DocumentService::dir() . '/' . $row['stored_name']);
        $this->assertStringNotContainsString('public', DocumentService::dir());
        $this->assertArrayHasKey('id', $this->upload('nic.png', self::PNG));
    }

    public function testRejectsContentThatDoesNotMatchExtension(): void
    {
        $this->assertArrayHasKey('error', $this->upload('evil.pdf', '<?php system($_GET["c"]); ?>'));
        $this->assertArrayHasKey('error', $this->upload('shell.php', self::PDF));
        $this->assertArrayHasKey('error', $this->upload('photo.png', self::PDF));
        $this->assertSame(0, (int) DB::value('SELECT COUNT(*) FROM employee_documents'));
    }

    public function testRejectsOversizeMissingAndUntitled(): void
    {
        $this->assertArrayHasKey('error', $this->upload('big.pdf', self::PDF . str_repeat('x', DocumentService::MAX_BYTES)));
        $this->assertArrayHasKey('error', $this->upload('a.pdf', self::PDF, '   '));
        $this->assertArrayHasKey('error', DocumentService::store($this->emp, 'T', ['error' => UPLOAD_ERR_NO_FILE], null));
        $this->assertStringContainsString('limit', DocumentService::store($this->emp, 'T', ['error' => UPLOAD_ERR_INI_SIZE], null)['error']);
    }

    public function testFilenameIsSanitisedAndDeleteRemovesFile(): void
    {
        $r = $this->upload("../../etc/pass\"wd<script>.pdf", self::PDF);
        $row = DB::one('SELECT * FROM employee_documents WHERE id=?', [$r['id']]);
        $this->assertDoesNotMatchRegularExpression('/[\/"<>]/', $row['original_name']);
        $path = DocumentService::dir() . '/' . $row['stored_name'];
        $this->assertTrue(DocumentService::delete($r['id']));
        $this->assertFileDoesNotExist($path);
        $this->assertFalse(DocumentService::delete($r['id']));
    }
}
