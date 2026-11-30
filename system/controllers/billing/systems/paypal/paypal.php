<?php

class systemPaypal extends billingPaymentSystem {

    public function getPaymentFormFields($order) {

        return [
            'paypal' => new fieldPaypal('paypal', [
                'options' => [
                    'paypal' => $this,
                    'order'  => $order
                ]
            ])
        ];
    }

    public function getSuccessOrderId(cmsRequest $request) {
        return $request->get('order_id', 0);
    }

    public function getPayHash($order) {

        $amount = $this->getPaymentOrderSumm($order['summ']);

        return hash_hmac('sha256', implode('|', [$order['id'], $amount, $this->options['currency'], $this->options['client_id']]), cmsConfig::get('server_secret'));
    }

}
