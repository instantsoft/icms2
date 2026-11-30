$(function() {

    let $container = $('#paypal-button-container');
    let bid = $container.data('bid');
    let sig = $container.data('bid-sig');
    let amount = $container.data('amount');
    let approve_url = $container.data('approve-url');
    let is_processing = false;

    if (typeof paypal === 'undefined') {
        return;
    }

    paypal.Buttons({
        style: {
            layout: 'vertical',
            color:  'blue',
            shape:  'rect'
        },
        createOrder: function(data, actions) {
            return actions.order.create({
                purchase_units: [{
                    custom_id: bid,
                    amount: {
                        value: amount
                    }
                }]
            });
        },
        onApprove: function(data, actions) {
            if (is_processing) { return; }
            is_processing = true;
            $container.addClass('loading-panel');
            return actions.order.capture().then(function(details) {

                let query = {
                    action: 'check',
                    bid: bid,
                    pid: data.orderID,
                    sig: sig
                };

                $.post(approve_url, query, function(result) {
                    is_processing = false;
                    $container.removeClass('loading-panel');
                    if (result.error){
                        alert(result.error);
                    }
                    if (result.url){
                        location.href = result.url;
                    }
                }, 'json').fail(function(xhr, status, error) {
                    $container.removeClass('loading-panel');
                    is_processing = false;
                    console.error('Server check failed:', error);
                });;
            }).catch(function(err) {
                $container.removeClass('loading-panel');
                is_processing = false;
                console.error('PayPal Capture Error:', err);
            });
        },
        onCancel: function(data) {
            $container.removeClass('loading-panel');
            is_processing = false;
        },
        onError: function(err) {
            is_processing = false;
            $container.removeClass('loading-panel');
            console.error('PayPal Pay Error:', err);
        }
    }).render('#paypal-button-container').then(function() {
        $container.removeClass('loading-panel');
    })
    .catch(function(err) {
        console.error('PayPal Init Error:', err);
    });
});