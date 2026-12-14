<?php
namespace CustomPay\Plugin\System\CustomPay\Payments;

\defined('_JEXEC') or die;

use Balbooa\Component\Gridbox\Site\Exceptions\PaymentException;
use Balbooa\Component\Gridbox\Site\Payments\Contracts\BasePayment;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

final class CustomPay extends BasePayment
{
    public const TYPE = 'custompay';

    protected string $type = self::TYPE;
    protected array $requiredSettings = [
        'secret_key' => 'Secret Key',
    ];

    public function onSubmit(): void
    {
        $payload = json_encode([
            'amount'       => $this->getOrderAmount(),
            'currency'     => $this->currency->code,
            'description'  => $this->getDescription(),
            'callback_url' => $this->getWebhookUrl(),
            'return_url'   => $this->getRedirectUrl(),
            'reference'    => (string) $this->order->id,
        ]);

        try {
            $response = $this->request($this->apiUrl('/payments'), $payload, [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->getSettingValue('secret_key'),
            ]);
        } catch (PaymentException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new PaymentException('CustomPay: payment was not created', 502);
        }

        $id = is_scalar($response->id ?? null) ? trim((string) $response->id) : '';
        $url = is_string($response->checkout_url ?? null) ? $response->checkout_url : '';
        if ($id === '' || !$this->isSecureUrl($url)) {
            throw new PaymentException('CustomPay: payment was not created', 502);
        }

        // The provider's payment ID is how the webhook finds the order.
        $this->updateOrderParams($id);
        header('Location: ' . $url);
    }

    public function onWebHook(): void
    {
        $raw = (string) file_get_contents('php://input');
        $signature = $_SERVER['HTTP_X_CUSTOMPAY_SIGNATURE'] ?? '';
        $expected = hash_hmac(
            'sha256',
            $raw,
            (string) $this->getSettingValue('secret_key')
        );

        if (!hash_equals($expected, $signature)) {
            http_response_code(400);
            return;
        }

        $event = json_decode($raw);
        $paymentId = is_scalar($event->payment_id ?? null) ? trim((string) $event->payment_id) : '';
        if (!is_object($event) || $paymentId === '') {
            http_response_code(400);
            return;
        }

        // Ignore gridbox_order_id from the URL; look up the unpaid order by payment ID.
        $this->order = null;
        $this->getOrderByParams($paymentId);

        if (!$this->order) {
            echo 'OK'; // already processed or unknown
            return;
        }

        $amount = $event->amount ?? null;
        $currency = is_string($event->currency ?? null) ? strtoupper($event->currency) : '';
        if (!is_numeric($amount)
            || number_format((float) $amount, 2, '.', '') !== $this->getOrderAmount()
            || $currency !== strtoupper($this->currency->code)) {
            http_response_code(400);
            return;
        }

        $status = is_string($event->status ?? null) ? $event->status : '';
        if ($status === 'paid') {
            $this->approveOrder($raw);
        } elseif (in_array($status, ['failed', 'cancelled'], true)) {
            $this->cancelOrder();
        }

        echo 'OK';
    }

    public function onAfterRedirect(): void
    {
        // The webhook sets the status; the buyer's return proves nothing.
    }

    protected function getOrderIdByParams(string $params): ?int
    {
        if ($params === '') {
            return null;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('o.id'))
            ->from($db->quoteName('#__gridbox_store_orders', 'o'))
            ->join('INNER', $db->quoteName('#__gridbox_store_orders_payment', 'p'), 'p.order_id = o.id')
            ->where($db->quoteName('o.params') . ' = ' . $db->quote($params))
            ->where($db->quoteName('o.published') . ' = 0')
            ->where($db->quoteName('p.type') . ' = ' . $db->quote(self::TYPE));
        $id = $db->setQuery($query, 0, 1)->loadResult();

        return $id ? (int) $id : null;
    }

    private function isSecureUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https';
    }

    private function apiUrl(string $path): string
    {
        $sandbox = ($this->settings->params->environment ?? 'production') === 'sandbox';

        return ($sandbox ? 'https://sandbox.custompay.example' : 'https://api.custompay.example') . $path;
    }
}
