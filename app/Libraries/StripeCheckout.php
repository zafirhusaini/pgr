<?php
namespace App\Libraries;

use App\Models\PaymentModel;
use RuntimeException;

/** Hosted Checkout only. The browser never posts payment credentials to PeakGear. */
class StripeCheckout
{
    public readonly string $mode;
    private string $key;
    private string $secret;

    public static function simulated(): bool
    {
        if (env('PAYMENTS_MODE', 'off') !== 'simulated') return false;
        $app = config('App');
        $local = in_array(parse_url($app->baseURL, PHP_URL_HOST), ['localhost','127.0.0.1'], true);
        return ($local && ENVIRONMENT === 'development')
            || (ENVIRONMENT === 'production' && str_starts_with($app->baseURL, 'https://')
                && $app->forceGlobalSecureRequests && config('Cookie')->secure);
    }

    public function __construct()
    {
        if (self::simulated()) {
            $this->mode = 'test';
            $this->key = $this->secret = '';
            return;
        }
        // This deployment branch does not accept gateway transactions on public hosts.
        // Preserve the isolated local Stripe fixture for regression testing only.
        $mode = (string) env('PAYMENTS_MODE', 'off');
        $this->key = (string) env('STRIPE_SECRET_KEY', '');
        $this->secret = (string) env('STRIPE_WEBHOOK_SECRET', '');
        $url = config('App')->baseURL;
        $local = in_array(parse_url($url, PHP_URL_HOST), ['localhost','127.0.0.1'], true);
        $allowed = match ($mode) {
            'test' => $local && str_ends_with(config('Database')->default['database'], '_test'),
            default => false,
        };
        $this->mode = $allowed && extension_loaded('curl')
            && preg_match('/^sk_'.$mode.'_[a-zA-Z0-9]{20,}$/D', $this->key)
            && preg_match('/^whsec_[a-zA-Z0-9]{20,}$/D', $this->secret) ? $mode : 'off';
    }

    public function methods(): array
    {
        if ($this->mode === 'off') return [];
        if (self::simulated()) return ['card'=>PaymentModel::METHODS['card']];
        $enabled = array_map('trim', explode(',', (string)env('PAYMENTS_METHODS','card')));
        return array_intersect_key(PaymentModel::METHODS, array_flip($enabled));
    }

    public function event(string $body, string $signature): ?array
    {
        if (self::simulated() || $this->mode === 'off' || strlen($body)>1048576) return null;
        $fields = [];
        foreach (explode(',', $signature) as $part) {
            [$key,$value] = array_pad(explode('=',trim($part),2),2,'');
            $fields[$key][] = $value;
        }
        $time = $fields['t'][0] ?? '';
        if (!ctype_digit($time) || abs(time()-(int)$time)>300) return null;
        $expected = hash_hmac('sha256', $time.'.'.$body, $this->secret);
        foreach ($fields['v1'] ?? [] as $digest) {
            if (!hash_equals($expected, $digest)) continue;
            $data = json_decode($body, true);
            if (($data['livemode'] ?? null) === ($this->mode==='live')
                && is_string($data['type'] ?? null) && is_array($data['data']['object'] ?? null)) return $data;
        }
        return null;
    }

    public function create(array $p): array
    {
        $ref = $p['transaction_reference'];
        $url = rtrim(config('App')->baseURL,'/').'/payments/'.$p['id'];
        return $this->request('checkout/sessions', [
            'mode'=>'payment','client_reference_id'=>$ref,'payment_method_types'=>[$p['payment_method']],
            'success_url'=>$url.'/return','cancel_url'=>$url,
            'expires_at'=>strtotime($p['created_at'])+3600,
            'payment_intent_data'=>['metadata'=>['reference'=>$ref]],
            'line_items'=>[['quantity'=>1,'price_data'=>['currency'=>'myr',
                'unit_amount'=>self::cents($p),'product_data'=>['name'=>'PeakGear rental '.$p['rental_code']]]]],
        ], $ref);
    }

    public static function cents(array $p): int
    {
        return (int)str_replace('.', '', $p['amount']);
    }

    public function session(string $id): array
    {
        return $this->request('checkout/sessions/'.rawurlencode($id).'?expand[]=payment_intent.latest_charge');
    }

    public function expire(array $p): void
    {
        $result = $this->request('checkout/sessions/'.rawurlencode($p['session_id']).'/expire', [], 'close-'.$p['transaction_reference']);
        if ($result['id']!==$p['session_id'] || ($result['status']??null)!=='expired' || ($result['payment_status']??null)!=='unpaid') {
            throw new RuntimeException('Could not close session.');
        }
    }

    public function refund(array $p, array $f): array
    {
        if ($f['provider_id']) return $this->request('refunds/'.rawurlencode($f['provider_id']));
        return $this->request('refunds', ['payment_intent'=>$p['intent_id'],'amount'=>self::cents($p),
            'metadata'=>['reference'=>$f['reference']]], $f['reference']);
    }

    protected function request(string $path, ?array $data=null, ?string $key=null): array
    {
        if (self::simulated() || $this->mode === 'off') throw new RuntimeException('Payments unavailable.');
        $curl = curl_init('https://api.stripe.com/v1/'.$path);
        $headers = ['Authorization: Bearer '.$this->key, 'Stripe-Version: 2025-03-31.basil'];
        if ($key) $headers[] = 'Idempotency-Key: '.$key;
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_CONNECTTIMEOUT=>4, CURLOPT_TIMEOUT=>15, CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2]);
        if ($data !== null) curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($data));
        $body = curl_exec($curl);
        $code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $result = json_decode((string)$body, true);
        // A timeout, rate limit or concurrent request is never proof of failure.
        if ($code===400 && ($result['error']['type']??'')==='invalid_request_error'
            && !isset($result['error']['payment_intent']) && $path==='checkout/sessions') {
            return ['rejected'=>true];
        }
        if ($code!==200 || !is_string($result['id']??null)) {
            log_message('error','Payment provider request unsuccessful (HTTP {code}).',['code'=>$code]);
            throw new RuntimeException('Provider unavailable.');
        }
        return $result;
    }
}
