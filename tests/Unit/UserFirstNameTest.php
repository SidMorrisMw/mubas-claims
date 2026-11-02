<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UserFirstNameTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function names(): array
    {
        return [
            'title then name' => ['Mr Giovannie Makondi', 'Giovannie'],
            'title with dot and initial' => ['Dr. P. Chikumba', 'P.'],
            'no title' => ['Enock Nkhoma', 'Enock'],
            'single word' => ['Enock', 'Enock'],
            'title only' => ['Prof', 'Prof'],
            'title only with dot' => ['Dr.', 'Dr.'],
            'several titles' => ['Prof. Dr. Jane Banda', 'Jane'],
            'upper case title' => ['MRS Chimwemwe Phiri', 'Chimwemwe'],
            'professor spelled out' => ['Professor Alice Mwale', 'Alice'],
            'extra spaces' => ['  Eng.   Tiyamike  Zulu ', 'Tiyamike'],
            'a name that starts like a title' => ['Mrs. Missy Hon', 'Missy'],
            'name that only begins with a title' => ['Drake Banda', 'Drake'],
        ];
    }

    #[DataProvider('names')]
    public function test_first_name_skips_leading_titles(string $name, string $expected): void
    {
        $this->assertSame($expected, (new User(['name' => $name]))->firstName());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function initialCases(): array
    {
        return [
            'title then two names' => ['Mr Giovannie Makondi', 'GM'],
            'title with dot and initial' => ['Dr. P. Chikumba', 'PC'],
            'no title' => ['Enock Nkhoma', 'EN'],
            'single word' => ['Enock', 'E'],
            'title and one name' => ['Dr Banda', 'B'],
            'three names use the first two' => ['Prof. Dr. Jane Mary Banda', 'JM'],
            'lower case' => ['mrs chimwemwe phiri', 'CP'],
            'title only' => ['Prof', 'PR'],
            'title only with dot' => ['Dr.', 'DR'],
            'extra spaces' => ['  Eng.   Tiyamike  Zulu ', 'TZ'],
            'name that only begins with a title' => ['Drake Banda', 'DB'],
        ];
    }

    #[DataProvider('initialCases')]
    public function test_initials_skip_leading_titles(string $name, string $expected): void
    {
        $this->assertSame($expected, (new User(['name' => $name]))->initials());
    }
}
