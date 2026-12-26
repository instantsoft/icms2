<?php
/**
 * Провайдер сервиса internetdata.io
 * Определяет только страну, ключ API не нужен
 */
class icmsInternetdata {

    /**
     * Название провайдера для селекта формы
     *
     * @var string
     */
    public static $title = 'internetdata.io';

    /**
     * Основной метод, возвращающий массив с данными
     *
     * @param string $ip ip адрес
     * @return array
     */
    public static function detect($ip) {

        $result = file_get_contents_from_url('https://api.internetdata.io/' . $ip, 3, true);

        if (empty($result['location']['country'])) {
            return [];
        }

        return [
            'city'         => '',
            'country'      => $result['location']['country_name'],
            'country_code' => $result['location']['country'],
            'latitude'     => '',
            'longitude'    => ''
        ];
    }

}
