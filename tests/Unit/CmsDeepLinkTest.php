<?php

namespace Tests\Unit;

use App\PageRepository;
use PHPUnit\Framework\TestCase;

class CmsDeepLinkTest extends TestCase {

    public function testGetCmsEditInfoWithShopifyProduct() {
        $page = [
            'id' => 123,
            'url' => 'https://georginawestley.co.uk/products/alexandra-palace-travel-poster',
            'og_details' => json_encode([
                'og_title' => 'Alexandra Palace',
                'cms' => [
                    'platform' => 'shopify',
                    'label' => 'Edit in Shopify',
                    'icon' => 'bi-shop',
                    'type' => 'product',
                    'store' => '738397-2',
                    'resource_id' => 8450353856820,
                    'admin_url' => 'https://admin.shopify.com/store/738397-2/products/8450353856820'
                ]
            ])
        ];

        $info = PageRepository::getCmsEditInfo($page);
        $this->assertNotNull($info);
        $this->assertEquals('https://admin.shopify.com/store/738397-2/products/8450353856820', $info['admin_url']);
        $this->assertEquals('Edit in Shopify', $info['label']);
        $this->assertEquals('bi-shop', $info['icon']);
        $this->assertEquals('shopify', $info['platform']);
        $this->assertEquals('product', $info['type']);
    }

    public function testGetCmsEditInfoWithWordPressPost() {
        $page = [
            'id' => 456,
            'url' => 'https://example.com/blog/my-post',
            'og_details' => json_encode([
                'cms' => [
                    'platform' => 'wordpress',
                    'label' => 'Edit in WordPress',
                    'icon' => 'bi-wordpress',
                    'type' => 'post',
                    'resource_id' => 42,
                    'admin_url' => 'https://example.com/wp-admin/post.php?post=42&action=edit'
                ]
            ])
        ];

        $info = PageRepository::getCmsEditInfo($page);
        $this->assertNotNull($info);
        $this->assertEquals('https://example.com/wp-admin/post.php?post=42&action=edit', $info['admin_url']);
        $this->assertEquals('Edit in WordPress', $info['label']);
        $this->assertEquals('bi-wordpress', $info['icon']);
    }

    public function testGetCmsEditInfoReturnsNullWhenNoCmsData() {
        $page = [
            'id' => 789,
            'url' => 'https://example.com/static',
            'og_details' => json_encode([
                'og_title' => 'Static Page'
            ])
        ];

        $this->assertNull(PageRepository::getCmsEditInfo($page));
        $this->assertNull(PageRepository::getCmsEditInfo([]));
    }
}
