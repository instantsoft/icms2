var icms = icms || {};

icms.subscriptions = (function ($) {

    var self = this;

    this.active_link = {};

    this.onDocumentReady = function () {

        this.setSubscribe();

        let list_wrap = document.getElementById('list-subscriptions');

        if (!list_wrap) {
            return;
        }

        const observer = new MutationObserver((mutationsList) => {
            for (const mutation of mutationsList) {
                if (mutation.type === 'childList' && mutation.addedNodes.length > 0) {
                    $(mutation.addedNodes).each(function() {
                        let btn = $(this).find('.subscriber');
                        self.initSubscribeBtn(btn);
                    });
                }
            }
        });

        observer.observe(list_wrap, {
            childList: true,
            subtree: false
        });
    };

    this.showLoader = function (){
        $(self.active_link).addClass('disabled is-busy');
    };

    this.hideLoader = function (){
        $(self.active_link).removeClass('disabled is-busy');
    };

    this.setResult = function (data){

        self.hideLoader();

        if(data.error){
            alert('error'); return;
        }

        if(data.confirm_url){
            icms.modal.openAjax(data.confirm_url, undefined, undefined, data.confirm_title); return;
        }

        if(data.confirm){
            icms.modal.openHtml(data.confirm, data.confirm_title); return;
        }

        if(data.modal_close){
            icms.modal.close();
        }

        if(data.success_text){
            icms.modal.alert(data.success_text);
        }

        $(self.active_link).data('issubscribe', data.is_subscribe);
        self.setSubscribe(icms.subscriptions.active_link);
        $(self.active_link).parent().find('.count-subscribers').html(data.count);

    };

    this.initSubscribeBtn = function (btn){

        let $btn = $(btn);
        let is_subscribe = +$btn.data('issubscribe');
        let text = $btn.data('text' + is_subscribe);

        if (+$btn.data('show_btn_title') === 1) {
            $('span', $btn).html(text);
        } else {
            $btn.attr('title', text).tooltip('dispose').tooltip();
        }

        $btn.attr('href', $btn.data('link' + is_subscribe))
            .toggleClass('subscribe', !is_subscribe)
            .toggleClass('btn-primary', !is_subscribe)
            .toggleClass('unsubscribe', !!is_subscribe)
            .toggleClass('btn-secondary', !!is_subscribe)
            .removeClass('is-busy');

        $btn.on('click', function () {

            self.active_link = this;

            self.showLoader();

            $.get($(this).attr('href'), $(this).data('target'), function(data){
                self.setResult(data);
            }, 'json');

            return false;
        });

        $btn.closest('.subscribe_wrap').find('.count-subscribers').on('click', function () {

            if(+$(this).text() === 0){
                return false;
            }

            let list_title = $(this).attr('title');

            icms.modal.showSpinner();

            $.get($(this).data('list_link'), {}, function(data){
                icms.modal.showContent(list_title, data.html);
            }, 'json');

            return false;
        });

    };

    this.setSubscribe = function (link){

        if(link) {
            self.initSubscribeBtn(link);
            return;
        }

        $('.subscriber').each(function(indx) {
            self.initSubscribeBtn(this);
        });
    };

    return this;

}).call(icms.subscriptions || {},jQuery);

function successSubscribe(form_data, result){
    icms.subscriptions.setResult(result);
}
