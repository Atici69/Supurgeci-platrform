<?php
declare(strict_types=1);

namespace Sp\Tests;

final class ShippingTest extends TestCase
{
    public function testCarriersTrackingUrlAndHeavyFee(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping']);
        $s = $app->settings();
        $s->set('store.shipping_fee', '50');
        $s->set('store.free_shipping_limit', '2000');
        $s->set('shipping.track.yurtici', 'https://kargo.example/takip?no={no}');
        $s->set('shipping.heavy_desi', '10');
        $s->set('shipping.heavy_fee', '30');
        $carriers = (array) $app->events()->filter('shop.carriers', []);
        $this->assertSame('Yurtiçi Kargo', $carriers['yurtici']);

        $pid = $app->container->get('catalog')->save(['name' => 'İstasyon', 'price' => 500, 'stock' => 5, 'track_stock' => 1, 'active' => 1, 'desi' => 6]);
        $cart = $app->container->get('cart');
        $cart->add($pid, 0, 1);
        $this->assertSame(50.0, $cart->totals()['shipping']);
        $cart->add($pid, 0, 1);
        $this->assertSame(80.0, $cart->totals()['shipping'], '12 desi: ağır gönderi ücreti eklenir');

        $order = $app->container->get('orders');
        $this->request('POST', '/odeme', ['email' => 'k@test.local', 'payment' => 'x', 'accept_terms' => '1']);
        $id = $app->db()->insert('orders', ['number' => 'SPG1', 'track_token' => str_repeat('b', 40), 'email' => 'k@test.local', 'status' => 'processing',
            'shipping_address' => '{}', 'billing_address' => '{}', 'payment_data' => '', 'customer_note' => '', 'admin_note' => '', 'created_at' => $app->db()->now(), 'updated_at' => $app->db()->now()]);
        $order->setStatus($id, 'shipped', '', true, 0, ['carrier' => 'yurtici', 'tracking_number' => 'AB 12']);
        $o = $order->find($id);
        $this->assertSame('https://kargo.example/takip?no=AB%2012', $o['tracking_url']);
        $this->assertSame('Yurtiçi Kargo', $o['carrier_label']);
        $mail = end($app->mailer()->sent);
        $this->assertContains('Yurtiçi Kargo', $mail['html']);
        $this->assertContains('https://kargo.example/takip?no=AB%2012', $mail['html']);
    }
}
