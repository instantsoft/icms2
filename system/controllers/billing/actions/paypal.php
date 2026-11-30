<?php
/**
 * @property \modelBilling $model
 */
class actionBillingPaypal extends cmsAction {

    use \icms\controllers\billing\traits\validatepay;

    const PAYPAL_OAUTH_API = '%s/v1/oauth2/token';
    const PAYPAL_ORDER_API = '%s/v2/checkout/orders/%s';

    private $token;
    private $base_url;
    private $account;
    private $client_id;
    private $secret;
    private $currency;

    public function run() {

        if ($this->options['in_mode'] === 'disabled') {
            return cmsCore::error404();
        }

        $action            = $this->request->get('action', '');
        $billing_order_id  = $this->request->get('bid', 0);
        $paypal_order_id   = preg_replace('/[^a-zA-Z0-9_-]/', '', $this->request->get('pid', ''));
        $billing_order_sig = $this->request->get('sig', '');

        if (!$this->request->isAjax()) {
            return cmsCore::error404();
        }

        if (!$billing_order_id || !$paypal_order_id || !$billing_order_sig || !$action) {
            return cmsCore::error404();
        }

        if (!in_array($action, ['check'], true)) {
            return cmsCore::error404();
        }

        $order = $this->model->getOperation($billing_order_id);
        if (!$order || $order['user_id'] != $this->cms_user->id) {
            return $this->error(LANG_BILLING_ERR_ORDER_ID);
        }

        if ($order['status'] != modelBilling::STATUS_CREATED) {
            return $this->error(LANG_BILLING_ERR_STATUS);
        }

        $paypal = $this->getPaymentSystem('paypal');
        if (!$paypal) {
            return cmsCore::error404();
        }

        $this->account   = $paypal->getOption('account');
        $this->client_id = $paypal->getOption('client_id');
        $this->secret    = $paypal->getOption('secret');
        $this->currency  = $paypal->getOption('currency');
        $this->base_url  = $paypal->getPaymentURL();

        $amount = $paypal->getPaymentOrderSumm($order['summ']);

        if (!hash_equals($paypal->getPayHash($order), $billing_order_sig)) {
            return $this->error(LANG_BILLING_SYSTEM_PAYPAL_ERROR_ORDER);
        }

        $this->token = $this->getPaypalAccessToken();
        if (!$this->token) {
            return $this->error(LANG_BILLING_SYSTEM_PAYPAL_ERROR_AUTH);
        }

        if (!$this->validatePaypalOrder($order['id'], $paypal_order_id, $amount)) {
            return $this->error(LANG_BILLING_SYSTEM_PAYPAL_ERROR_AUTH);
        }

        return $this->success($order['id']);
    }

    private function error($error) {
        return $this->cms_template->renderJSON([
            'success' => false,
            'error'   => $error,
            'url'     => href_to('billing', 'fail')
        ]);
    }

    private function success($billing_order_id) {
        return $this->cms_template->renderJSON([
            'success' => true,
            'error'   => false,
            'url'     => href_to('billing', 'success', ['paypal'], ['order_id' => $billing_order_id])
        ]);
    }

    private function validatePaypalOrder($billing_order_id, $paypal_order_id, $amount) {

        $ch = curl_init(sprintf(self::PAYPAL_ORDER_API, $this->base_url, $paypal_order_id));

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Authorization: Bearer ' . $this->token
            ]
        ]);

        $result = curl_exec($ch);
        $error  = curl_error($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($error || $http_code !== 200 || $result === false) {
            return false;
        }

        $result = json_decode($result, true);

        $unit = $result['purchase_units'][0] ?? [];
        $capture = $unit['payments']['captures'][0] ?? [];
        $payee   = $unit['payee'] ?? [];

        // Проверяем статус и заказа, и реального списания (capture)
        if (($result['status'] ?? '') !== 'COMPLETED' || ($capture['status'] ?? '') !== 'COMPLETED') {
            return false;
        }

        $custom_id = $capture['custom_id'] ?? ($unit['custom_id'] ?? '');
        if (!$custom_id || (string)$custom_id !== (string)$billing_order_id) {
            return false;
        }

        // Проверяем владельца мерчанта
        $merchant_email = $payee['email_address'] ?? '';
        if (!$this->account || strcasecmp($this->account, $merchant_email) !== 0) {
            return false;
        }

        // Проверяем валюту и фактически списанную сумму
        $paid_currency = $capture['amount']['currency_code'] ?? ($unit['amount']['currency_code'] ?? '');
        $paid_amount   = (string)($capture['amount']['value'] ?? '0.00');

        if ($paid_currency !== $this->currency) {
            return false;
        }

        if ($paid_amount !== $amount) {
            return false;
        }

        $transaction_id = $capture['id'] ?? $paypal_order_id;
        if (!$transaction_id) {
            return false;
        }

        return $this->model->acceptPayment($billing_order_id, $transaction_id);
    }

    private function getPaypalAccessToken() {

        $ch = curl_init(sprintf(self::PAYPAL_OAUTH_API, $this->base_url));

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_USERPWD        => $this->client_id . ':' . $this->secret,
            CURLOPT_POSTFIELDS     => 'grant_type=client_credentials',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Accept-Language: en_US',
            ]
        ]);

        $result = curl_exec($ch);
        $error  = curl_error($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($error || $http_code !== 200 || $result === false) {
            return false;
        }

        $result = json_decode($result, true);

        return $result['access_token'] ?? false;
    }

}
