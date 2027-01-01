<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Network;
use App\Models\PublisherAccount;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Starting directory. Facts come from each network's own pages as read on 1 Jan 2027;
 * anything not confirmed is left empty rather than guessed. Edit freely in the admin.
 */
class DirectorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = ['Tech and electronics', 'Home office', 'Software and SaaS', 'Home and garden', 'Fashion', 'Health and beauty', 'Travel', 'Finance', 'Marketplaces'];
        foreach ($categories as $name) {
            Category::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name]);
        }

        $networks = [
            [
                'slug' => 'amazon-associates', 'name' => 'Amazon Associates (Creators API)', 'type' => 'in_house',
                'website' => 'https://affiliate-program.amazon.com', 'docs_url' => 'https://affiliate-program.amazon.com/creatorsapi/docs/',
                'commission_model' => 'CPS', 'auth_types' => ['oauth_client'], 'driver' => null,
                'application_requirements' => 'Creators API needs final acceptance into Associates and qualified sales; access is lost after 30 days with no qualified sales.',
                'notes' => 'OAuth 2.0 client credentials (1-hour token). GetItems and SearchItems. No feeds or webhooks found. PA-API 5.0 now returns 403.',
                'limits' => [['general', 1, 1], ['daily', 8640, 86400]],
                'categories' => ['Tech and electronics', 'Home office', 'Marketplaces'],
            ],
            [
                'slug' => 'awin', 'name' => 'Awin', 'type' => 'network', 'website' => 'https://www.awin.com',
                'docs_url' => 'https://help.awin.com/apidocs/introduction-1', 'commission_model' => 'CPS',
                'auth_types' => ['api_key'], 'has_product_feed' => true, 'driver' => 'awin',
                'notes' => 'Bearer token from the Awin dashboard. Transactions in 31-day windows. Product feeds as XML or CSV. ShareASale moved onto Awin.',
                'limits' => [['general', 20, 60]],
                'categories' => ['Fashion', 'Home and garden', 'Travel', 'Software and SaaS'],
            ],
            [
                'slug' => 'impact', 'name' => 'impact.com', 'type' => 'network', 'website' => 'https://impact.com',
                'docs_url' => 'https://integrations.impact.com/partner-api-reference', 'commission_model' => 'CPS',
                'auth_types' => ['basic'], 'has_product_feed' => true, 'driver' => 'impact',
                'notes' => 'HTTP Basic with Account SID and Auth Token; scopes set per API category (read-only is enough). Sends RateLimit headers and 429 with Retry-After.',
                'limits' => [['actions', 500, 3600], ['reports', 250, 3600], ['products', 3000, 3600], ['general', 1000, 3600]],
                'categories' => ['Software and SaaS', 'Fashion', 'Finance'],
            ],
            [
                'slug' => 'cj', 'name' => 'CJ Affiliate', 'type' => 'network', 'website' => 'https://www.cj.com',
                'docs_url' => 'https://developers.cj.com', 'commission_model' => 'CPS',
                'auth_types' => ['api_key'], 'driver' => 'cj',
                'notes' => 'Personal access token plus CID. Commissions via GraphQL, 31-day windows, 10,000 rows a page. Clicks only from CSV reports.',
                'limits' => [['rest', 25, 60], ['graphql', 200, 300]],
                'categories' => ['Travel', 'Finance', 'Tech and electronics'],
            ],
            [
                'slug' => 'rakuten-advertising', 'name' => 'Rakuten Advertising', 'type' => 'network',
                'website' => 'https://rakutenadvertising.com', 'commission_model' => 'CPS', 'auth_types' => ['api_key'],
                'notes' => 'Short-lived bearer token from the developer portal; separate security token for advanced reports. Transactions last 30 days; product search up to 5,000 results. Rate limits not confirmed.',
                'categories' => ['Fashion', 'Tech and electronics'],
            ],
            [
                'slug' => 'admitad', 'name' => 'Admitad', 'type' => 'network', 'website' => 'https://www.admitad.com',
                'docs_url' => 'https://developers.mitgo.com/hc/en-us/categories/34481291136402-Admitad-API-for-Publishers',
                'commission_model' => 'CPS', 'auth_types' => ['oauth_code', 'oauth_client'],
                'notes' => 'Client id and secret with access-token refresh; has a third-party app authorisation flow. Rate limits and token lifetime not confirmed.',
                'categories' => ['Marketplaces', 'Travel'],
            ],
            [
                'slug' => 'daraz-bd', 'name' => 'Daraz Affiliate (Bangladesh)', 'type' => 'marketplace',
                'website' => 'https://www.daraz.com.bd', 'signup_url' => 'https://www.daraz.com.bd/wow/i/bd/help-pages/daraz-affiliate-program',
                'cookie_days' => 7, 'commission_model' => 'CPS', 'payout_min' => 2500, 'payout_currency' => 'BDT',
                'payment_schedule' => 'Invoice by the 7th for last month; paid within 15 days',
                'auth_types' => ['csv'], 'driver' => 'csv',
                'notes' => 'Commission up to 12% on net sales. No API or feed; import dashboard reports as CSV.',
                'countries' => ['BD'],
                'categories' => ['Marketplaces', 'Tech and electronics', 'Fashion'],
            ],
            [
                'slug' => 'shareasale', 'name' => 'ShareASale (now on Awin)', 'type' => 'network',
                'website' => 'https://www.awin.com', 'auth_types' => ['api_key'], 'driver' => 'awin',
                'notes' => 'ShareASale accounts moved to the Awin platform; connect through the Awin adapter.',
                'categories' => ['Home and garden', 'Fashion'],
            ],
            ['slug' => 'partnerize', 'name' => 'Partnerize', 'type' => 'network', 'website' => 'https://partnerize.com', 'notes' => 'Not researched yet.'],
            ['slug' => 'flexoffers', 'name' => 'FlexOffers', 'type' => 'network', 'website' => 'https://www.flexoffers.com', 'notes' => 'Not researched yet.'],
        ];

        foreach ($networks as $data) {
            $limits = $data['limits'] ?? [];
            $countries = $data['countries'] ?? [];
            $cats = $data['categories'] ?? [];
            unset($data['limits'], $data['countries'], $data['categories']);

            $network = Network::updateOrCreate(['slug' => $data['slug']], $data);

            foreach ($limits as [$group, $max, $window]) {
                $network->rateLimitRules()->updateOrCreate(['endpoint_group' => $group], ['max_requests' => $max, 'window_seconds' => $window, 'source' => 'docs']);
            }
            foreach ($countries as $code) {
                $network->countries()->firstOrCreate(['country_code' => $code, 'role' => 'publisher_allowed']);
            }
            $network->categories()->syncWithoutDetaching(Category::whereIn('name', $cats)->pluck('id'));

            PublisherAccount::firstOrCreate(['network_id' => $network->id]);
        }
    }
}
