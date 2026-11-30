<?php
/**
 * Поле используется только для Биллинга
 */
class fieldPaypal extends cmsFormField {

    public $title       = 'PayPal';
    public $is_public   = false;
    public $sql         = '';
    public $is_virtual  = true;
    public $allow_index = false;
    public $var_type    = 'string';

    public function parse($value) {
        return html($value, false);
    }

    public function getInput($value) {

        $paypal = $this->getOption('paypal');
        $order  = $this->getOption('order');

        if (!is_array($order) || !$paypal instanceof systemPaypal) {
            return '';
        }

        $client_id = $paypal->getOption('client_id');
        if (!$client_id) {
            return '';
        }

        $url_params = [
            'client-id' => $client_id,
            'currency'  => $paypal->getOption('currency')
        ];

        $paypal_script_url = 'https://www.paypal.com/sdk/js?' . http_build_query($url_params);

        cmsTemplate::getInstance()->addJS($paypal_script_url);
        cmsTemplate::getInstance()->addControllerJS('paypal');

        $amount    = $paypal->getPaymentOrderSumm($order['summ']);
        $order_sig = $paypal->getPayHash($order);

        return '<div id="paypal-button-container" class="paypal-button-container loading-panel is-big" data-amount="' . $amount . '" data-bid="' . $order['id'] . '" data-bid-sig="' . $order_sig . '" data-approve-url="' . href_to('billing', 'paypal') . '"></div>';
    }

}
