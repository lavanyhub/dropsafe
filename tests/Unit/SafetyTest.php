<?php

declare(strict_types=1);

namespace DropSafe\Tests\Unit;

use DropSafe\Core\Cache;
use DropSafe\Core\ClientIp;
use DropSafe\Core\Totp;
use DropSafe\Integration\Courier;
use DropSafe\Integration\Ga4;
use DropSafe\Service\CheckoutError;
use DropSafe\Service\ImageStore;
use DropSafe\Service\Links;
use PHPUnit\Framework\TestCase;

final class SafetyTest extends TestCase
{
    public function testCodesMatchTheStandardAndWorkOnce(): void
    {
        // RFC 6238 test vector: secret "12345678901234567890", time 59, last six digits of 94287082
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        self::assertSame('287082', Totp::code($secret, 1));
        $step = Totp::verify($secret, '287082', 0, 59);
        self::assertSame(1, $step);
        self::assertNull(Totp::verify($secret, '287082', $step, 59), 'A used code is dead');
        self::assertNull(Totp::verify($secret, '287082', 0, 400), 'An old code is dead');
    }

    public function testVisitorAddressCannotBeFaked(): void
    {
        $fake = ['REMOTE_ADDR' => '8.8.8.8', 'HTTP_CF_CONNECTING_IP' => '1.2.3.4'];
        self::assertSame('8.8.8.8', ClientIp::from($fake, true));
        $real = ['REMOTE_ADDR' => '104.16.5.5', 'HTTP_CF_CONNECTING_IP' => '1.2.3.4'];
        self::assertSame('1.2.3.4', ClientIp::from($real, true));
        self::assertSame('104.16.5.5', ClientIp::from($real, false));
        self::assertTrue(ClientIp::inRange('2606:4700::1', '2606:4700::/32'));
    }

    public function testSignedLinksFitOneOrderAndOnePurpose(): void
    {
        $links = new Links('https://x.test', 'key');
        parse_str((string) parse_url($links->track('abc'), PHP_URL_QUERY), $query);
        self::assertTrue($links->valid('track', 'abc', $query['k']));
        self::assertFalse($links->valid('track', 'abd', $query['k']));
        self::assertFalse($links->valid('review', 'abc', $query['k']));
    }

    public function testCourierChoiceAndZones(): void
    {
        $courier = new Courier('', '', '500081', new Cache(sys_get_temp_dir()));
        $near = Courier::choose($courier->rates('500034', 500, false));
        $far = Courier::choose($courier->rates('110016', 500, false));
        self::assertLessThan($far['cost'], $near['cost']);
        self::assertNotSame('Budget Road', $near['name'], 'Cheapest but badly rated must lose');
        self::assertSame([], $courier->rates('781001', 500, true), 'No COD in the remote zone');
        self::assertSame([], $courier->rates('999999', 500, false));
        self::assertGreaterThan($near['cost'], Courier::choose($courier->rates('500034', 1600, false))['cost']);
    }

    public function testUploadedFilesMustReallyBePictures(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($file, "\xFF\xD8\xFF<?php system('id'); ?>");
        try {
            (new ImageStore(sys_get_temp_dir()))->save($file, 'bad-file');
            self::fail('A fake picture was accepted');
        } catch (CheckoutError) {
            self::assertFileDoesNotExist(sys_get_temp_dir() . '/bad-file-400.webp');
        }
        $this->expectException(CheckoutError::class);
        (new ImageStore(sys_get_temp_dir()))->save($file, '../../etc/x');
    }

    public function testServerSaleReportForGa4(): void
    {
        $event = Ga4::purchase(['ga_client_id' => '12.34', 'visitor_id' => 'v', 'created_at' => '2027-01-01 00:00:00',
            'confirmed_at' => '2027-01-01 00:00:00', 'public_id' => 'abc', 'total' => 149900, 'shipping' => 0, 'coupon_code' => null], []);
        self::assertSame('12.34', $event['client_id']);
        self::assertSame('abc', $event['events'][0]['params']['transaction_id']);
        self::assertEquals(1499, $event['events'][0]['params']['value']);
    }
}
