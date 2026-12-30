<?php
/**
 * Провайдер сервиса ip2location.io
 * Ключ API не обязателен
 */
class icmsIp2location {

    /**
     * Название провайдера для селекта формы
     *
     * @var string
     */
    public static $title = 'ip2location.io';

    /**
     * Основной метод, возвращающий массив с данными
     *
     * @param string $ip ip адрес
     * @return array
     */
    public static function detect($ip) {

        $result = file_get_contents_from_url('https://api.ip2location.io/?ip=' . urlencode($ip), 3, true);

        if (!$result || empty($result['country_code'])) {
            return [];
        }

        return [
            'city'         => $result['city_name'] ?? '',
            'country'      => $result['country_name'] ?? '',
            'country_code' => $result['country_code'],
            'latitude'     => $result['latitude'] ?? '',
            'longitude'    => $result['longitude'] ?? ''
        ];
    }

}
