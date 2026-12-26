<?php
/**
 * Класс работы с базой данных
 */
#[\AllowDynamicProperties]
class cmsDatabase {

    private static $instance;

    /**
     * Префикс таблиц
     * @var string
     */
    public $prefix;

    /**
     * deprecated, use cmsDebugging
     */
    public $query_count = 0;
    public $query_list  = [];

    /**
     * Массив кешированного списка полей для запрашиваемых таблиц
     * @var array
     */
    private $table_fields = [];

    /**
     * Объект, представляющий подключение к серверу MySQL
     * @var \mysqli
     */
    private $mysqli;

    /**
     * Время соединения с базой
     * @var integer
     */
    private $init_start_time;

    /**
     * Время, через которое при PHP_SAPI == 'cli' нужно сделать реконнект
     * для случаев, когда mysql.connect_timeout по дефолту (60 с) и переопределить это поведение нельзя
     * @var integer
     */
    private $reconnect_time = 60;

    /**
     * Ошибка подключения к базе
     * @var boolean|string
     */
    private $connect_error = false;

    /**
     * В случае ошибки запроса не умирать
     * @var boolean|null
     */
    public $query_quiet = null;

    /**
     * Настройки базы данных
     * @var array
     */
    private $options = [
        'db_charset' => 'utf8'
    ];

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self;
        }
        return self::$instance;
    }

//============================================================================//
//============================================================================//

    public function __construct($options = []) {

        $this->setOptions($options ? $options : cmsConfig::getInstance()->getAll());

        $this->connect();
    }

    public function __destruct() {
        if ($this->ready()) {

            // откатываемся, если была транзакция и ошибка в ней
            if (!$this->isAutocommitOn() && $this->mysqli->errno) {
                $this->rollback();
            }

            $this->mysqli->close();
        }
    }

    /**
     * Устанавливает массив опций для работы с БД
     * @param array $options
     */
    public function setOptions($options) {
        $this->options = array_merge($this->options, $options);
    }

    /**
     * Устанавливает опцию по ключу
     * @param string $key Ключ опции
     * @param mixed $value Значение
     */
    public function setOption($key, $value) {
        $this->options[$key] = $value;
    }

    public function __get($name) {
        if ($name === 'nestedSets') {
            $this->nestedSets = new cmsNestedsets($this);
            return $this->nestedSets;
        }
    }

    /**
     * Установка соединения с базой данных
     * @return boolean
     */
    private function connect() {

        if (!empty($this->options['debug'])) {
            cmsDebugging::pointStart('db');
        }

        mysqli_report(MYSQLI_REPORT_STRICT);

        try {
            $this->mysqli = new mysqli($this->options['db_host'], $this->options['db_user'], $this->options['db_pass'], $this->options['db_base']);
        } catch (Exception $e) {

            $this->connect_error = $e->getMessage();
        }

        if($this->connect_error){
            return false;
        }

        $this->setCharset($this->options['db_charset']);

        if (!empty($this->options['clear_sql_mode'])) {
            $this->mysqli->query("SET sql_mode=''");
        }

        // Устанавливаем ключ шифрования, если он задан в конфиге
        if (!empty($this->options['aes_key'])) {
            $key = $this->mysqli->real_escape_string($this->options['aes_key']);
            $this->mysqli->query("SELECT @aeskey:='{$key}'");
        }

        if (!empty($this->options['debug'])) {
            cmsDebugging::pointProcess('db', [
                'data' => 'Database connection'
            ], 3);
        }

        $this->setTimezone();

        $this->setDbPrefix($this->options['db_prefix']);

        $this->init_start_time = time();

        cmsDebugging::pointSetDescription('db', function() {

            $sql_server_info = $this->getServerInfo();

            return $sql_server_info['type'].' '.$sql_server_info['version'];
        });

        return true;
    }

    /**
     * Задаёт набор символов по умолчанию
     * @return boolean
     */
    public function setCharset($charset) {
        return $this->mysqli->set_charset($charset);
    }

    /**
     * Меняем базу данных, заданную по умолчанию
     * @return boolean
     */
    public function changeDb($db_name) {
        return $this->mysqli->select_db($db_name);
    }

    /**
     * Устанавливаем/меняем префикс таблиц
     * @return boolean
     */
    public function setDbPrefix($db_prefix) {
        $this->prefix = $db_prefix;
        return true;
    }

    /**
     * Соединение установлено успешно
     * @return boolean
     */
    public function ready() {
        return $this->connect_error === false;
    }

    /**
     * Возвращает ошибку соединения с БД
     * @return string
     */
    public function connectError() {
        return $this->connect_error;
    }

    /**
     * Устанавливает соединение с БД,
     * если оно было прервано
     *
     * @param boolean $is_force Принудительно делать реконнект
     * @return boolean
     */
    public function reconnect($is_force = false) {

        if ($is_force || !$this->ping()) {

            $this->mysqli->close();

            return $this->connect();
        }

        return true;
    }

    /**
     * Проверяет соединение с сервером
     * Если коннект потерян, возвращает false,
     * Если нет, true
     *
     * @return bool
     */
    public function ping() {

        $this->mysqli->query('SELECT LAST_INSERT_ID()');

        return $this->mysqli->errno == 2006 ? false : true;
    }

    public function getStat() {

        if (isset($this->mysqli->stat)) {
            return $this->mysqli->stat;
        }

        return '';
    }

    /**
     * Возвращает информацию о сервере
     * Версию и тип (mysql или mariadb)
     * ['version' => '8.0.0', 'type' => 'MySQL']
     *
     * @return array
     */
    public function getServerInfo() {

        $res = [
            'version' => 'N/A',
            'type' => 'MySQL'
        ];

        $result = $this->query('SELECT @@version as v');

        $data = $this->fetchAssoc($result);
        $this->freeResult($result);

        if ($data) {

            preg_match('#[0-9]+\.[0-9]+\.[0-9]+#u', $data['v'], $version);
            if (isset($version[0])) {
                $res['version'] = $version[0];
            }

            if (stripos($data['v'], 'mariadb') !== false) {
                $res['type'] = 'MariaDB';
            }
        }

        return $res;
    }

    /**
     * Устанавливает таймзону соединения
     * @return $this
     */
    public function setTimezone() {
        $this->query("SET `time_zone` = '%s'", date('P'));
        return $this;
    }

    /**
     * Устанавливает локаль сообщений БД
     * @return $this
     */
    public function setLcMessages() {
        if (defined('LC_LANGUAGE_TERRITORY')) {
            $this->mysqli->query("SET lc_messages = '" . LC_LANGUAGE_TERRITORY . "'");
        }
        return $this;
    }

    /**
     * Возвращает ID последней вставленной записи из таблицы
     * При работе с транзакциями вызывать необходимо до коммита
     *
     * @return integer
     */
    public function lastId(){
        return $this->mysqli->insert_id;
    }

    /**
     * Возвращает значение переменной сервера
     *
     * @param string $value
     * @return mixed
     */
    public function getSqlVariableValue($value) {

        $value = $this->escape($value);

        $result = $this->query("show variables like '{$value}'");

        $data = $this->fetchAssoc($result);
        $this->freeResult($result);

        return $data['Value'] ?? null;
    }

//============================================================================//
//===================== Транзакции (только innodb) ===========================//

    /**
     * Включает автокоммит транзакций MySQL
     *
     * @return $this
     */
    public function autocommitOn() {

        $this->query_quiet = null;

        $this->mysqli->autocommit(true);

        return $this;
    }

    /**
     * Выключает автокоммит транзакций MySQL
     *
     * @return $this
     */
    public function autocommitOff() {

        $this->mysqli->autocommit(false);

        // чтобы внутри транзакции при ошибке запроса всё не умирало
        $this->query_quiet = true;

        return $this;
    }

    /**
     * Проверяет, включен ли автокоммит транзакций
     *
     * @return boolean
     */
    public function isAutocommitOn() {

        $result = $this->mysqli->query('SELECT @@autocommit');

        if ($result) {

            $row = $result->fetch_row();

            $result->free();

            return isset($row[0]) && $row[0] == 1;
        }

        return false;
    }

    /**
     * Откатывает текущую транзакцию
     *
     * @return $this
     */
    public function rollback() {
        $this->mysqli->rollback();
        return $this;
    }

    /**
     * Успешно завершает текущую транзакцию
     *
     * @return $this
     */
    public function commit() {
        $this->mysqli->commit();
        return $this;
    }

    /**
     * Стартует транзакцию
     *
     * @return $this
     */
    public function beginTransaction() {
        $this->mysqli->begin_transaction();
        return $this;
    }

//============================================================================//
//============================================================================//

    /**
     * Подготавливает строку перед запросом
     *
     * @param string|array $string
     * @return string|array
     */
    public function escape($string) {

        if (is_array($string)) {
            foreach ($string as $key => $value) {
                $string[$key] = $this->escape($value);
            }
            return $string;
        }

        return $this->mysqli->real_escape_string((string) $string);
    }

    /**
     * Формирует префиксы таблиц в SQL запросе
     * @param string $sql
     * @return string
     */
    public function replacePrefix($sql) {
        return str_replace([
            '{#}{users}', '{users}', '{#}'
        ], [
            $this->options['db_users_table'], $this->options['db_users_table'], $this->prefix
        ], $sql);
    }

    /**
     * Выполняет запрос в базе
     *
     * @param string $sql Строка запроса
     * @param array|string $params Аргументы запроса, которые будут переданы в vsprintf
     * @param boolean $quiet В случае ошибки запроса отдавать false, а не "умирать"
     * @return boolean
     */
    public function query($sql, $params = false, $quiet = false) {

        if (!$this->ready()) { return false; }

        if (!empty($this->options['debug'])) {
            cmsDebugging::pointStart('db');
        }

        $sql = $this->replacePrefix($sql);

        if ($params) {

            if (!is_array($params)) {
                $params = [$params];
            }

            foreach ($params as $index => $param) {
                if (!is_numeric($param)) {
                    $params[$index] = $this->escape($param);
                }
            }

            $sql = vsprintf($sql, $params);
        }

        // Проверяем потерю соединения с БД
        if (PHP_SAPI === 'cli' && (time() - $this->init_start_time) >= $this->reconnect_time) {
            $this->reconnect();
        }

        $result = $this->mysqli->query($sql);

        if (!empty($this->options['debug'])) {
            cmsDebugging::pointProcess('db', [
                'data' => $sql
            ]);
        }

        if (!$this->mysqli->errno) {
            return $result;
        }

        $error_msg = defined('ERR_DATABASE_QUERY') ? sprintf(ERR_DATABASE_QUERY, $this->error()) : $this->error();

        error_log($error_msg);

        if ($quiet || $this->query_quiet === true) {
            return false;
        }

        if (PHP_SAPI === 'cli') {
            throw new Exception($error_msg);
        }

        return cmsCore::error($error_msg, $sql);
    }

    /**
     * Подготавливает значение $value поля $field для вставки в запрос
     *
     * @param string $field
     * @param string $value
     * @param boolean $array_as_json Переходная опция для миграции с Yaml на Json
     * @return string
     */
    public function prepareValue($field, $value, $array_as_json = false){

        $is_date_field = strpos($field, 'date_') === 0;
        $is_enc_field = strpos($field, 'enc_') === 0;

        // если значение поля - массив,
        // то преобразуем его в YAML или JSON
        if (is_array($value) && !$is_enc_field) {

            $value = $array_as_json
                ? cmsModel::arrayToString($value)
                : cmsModel::arrayToYaml($value);

            return "'" . $this->escape($value) . "'";
        }

        // Поля даты
        if ($is_date_field) {
            if ($value === false || $value === 0) {
                return 'NULL';
            }
            if ($value === '' || is_null($value)) {
                return 'CURRENT_TIMESTAMP';
            }
        }

        // Поля шифрования
        if ($is_enc_field) {

            // Если передан массив, то в нулевом индексе должен быть
            // ключ шифрования, а в первом непосредственно данные

            $aes_key = is_array($value) ? "'" . $this->escape($value[0]) . "'" : '@aeskey';
            $value   = is_array($value) ? $value[1] : $value;

            if (is_array($value)) {
                $value = base64_encode(cmsModel::arrayToString($value));
            } elseif ($value !== '' && !is_null($value)) {
                $value = base64_encode($value);
            } else {
                return 'NULL';
            }

            $value = $this->escape($value);

            return "AES_ENCRYPT('{$value}', {$aes_key})";
        }

        // Булевы значения
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        // Обработка значения через функцию
        if ($value instanceof Closure) {
            return $value($this);
        }

        // NULL для пустых строк и значений
        if ($value === '' || is_null($value)) {
            return 'NULL';
        }

        // Обычные строки, убираем только пробелы и NUL-байт
        return "'" . $this->escape(trim($value, " \0")) . "'";
    }

    public function freeResult($result) {
        $result->close();
    }

    public function affectedRows() {
        return $this->mysqli->affected_rows;
    }

    public function numRows($result) {
        if (!$result) {
            return 0;
        }
        return $result->num_rows;
    }

    public function fetchAssoc($result) {
        return $result->fetch_assoc();
    }

    public function fetchRow($result) {
        return $result->fetch_row();
    }

    public function fetchAll($result) {

        // Если драйвер mysqlnd или PHP >= 8.1.0
        if (method_exists($result, 'fetch_all')) {
            return $result->fetch_all(MYSQLI_ASSOC);
        }

        // совместимость с libmysqlclient
        $data = [];

        while ($item = $result->fetch_assoc()) {
            $data[] = $item;
        }

        return $data;
    }

    public function error() {
        return $this->mysqli->error;
    }

//============================================================================//
//============================================================================//

    /**
     * Выполняет запрос UPDATE
     *
     * @param string $table Таблица
     * @param string $where Критерии запроса
     * @param array $data Массив[Название поля] = значение поля
     * @param boolean $skip_check_fields Не проверять наличие обновляемых полей
     * @param boolean $array_as_json Переходная опция для миграции с Yaml на Json
     * @return boolean
     */
    public function update($table, $where, $data, $skip_check_fields = false, $array_as_json = false) {

        if (empty($data)) {
            return false;
        }

        if (!$skip_check_fields) {
            $table_fields = $this->getTableFields($table);
        }

        $set = [];

        foreach ($data as $field => $value) {
            if (!$skip_check_fields && !in_array($field, $table_fields)) {
                continue;
            }
            $value = $this->prepareValue($field, $value, $array_as_json);
            $set[] = "`{$field}` = {$value}";
        }

        if (!$set) {
            return false;
        }

        $set = implode(', ', $set);

        $sql = "UPDATE {#}{$table} i SET {$set} WHERE {$where}";

        return $this->query($sql) ? true : false;
    }

    /**
     * Выполняет запрос INSERT
     *
     * @param string $table Таблица
     * @param array $data Массив[Название поля] = значение поля
     * @param boolean $skip_check_fields Не проверять наличие обновляемых полей
     * @param boolean $array_as_json Переходная опция для миграции с Yaml на Json
     * @param boolean $ignore Пропускать записи, если при вставке возникают ошибки (INSERT IGNORE)
     * @return boolean|integer ID вставленной записи
     */
    public function insert($table, $data, $skip_check_fields = false, $array_as_json = false, $ignore = false){

        if(empty($data) || !is_array($data)) { return false; }

        if(!$skip_check_fields){
            $table_fields = $this->getTableFields($table);
        }

        $fields = $values = [];

        foreach ($data as $field => $value){

            if(!$skip_check_fields && !in_array($field, $table_fields)){
                continue;
            }

            $fields[] = "`$field`";
            $values[] = $this->prepareValue($field, $value, $array_as_json);

        }

        if(!$fields){ return false; }

        $fields = implode(', ', $fields);
        $values = implode(', ', $values);

        $sql = "INSERT ".($ignore ? 'IGNORE ': '')."INTO {#}{$table} ({$fields})\nVALUES ({$values})";

        if ($this->query($sql)) { return $this->lastId(); }

        return false;
    }

    /**
     * Выполняет запрос INSERT
     * при совпадении PRIMARY или UNIQUE ключа выполняет UPDATE вместо INSERT
     *
     * @param string $table Таблица
     * @param array $data Массив данных для вставки в таблицу
     * @param ?array $update_data Массив данных для обновления при совпадении ключей
     * @param boolean $array_as_json Переходная опция для миграции с Yaml на Json
     * @return boolean|integer
     */
    public function insertOrUpdate(string $table, array $data, $update_data = null, $array_as_json = false) {

        if (!$data){
            return false;
        }

        $fields = [];
        $values = [];
        $set    = [];

        foreach ($data as $field => $value) {

            $value = $this->prepareValue($field, $value, $array_as_json);

            $fields[] = "`$field`";
            $values[] = $value;

            if (!$update_data) {
                $set[] = "`{$field}` = {$value}";
            }
        }

        if (is_array($update_data)) {
            foreach ($update_data as $field => $value) {

                $value = $this->prepareValue($field, $value, $array_as_json);

                $set[] = "`{$field}` = {$value}";
            }
        }

        $fields = implode(', ', $fields);
        $values = implode(', ', $values);
        $set    = implode(', ', $set);

        $sql = "INSERT INTO {#}{$table} ({$fields})\nVALUES ({$values})";
        if ($set) {
            $sql .= " ON DUPLICATE KEY UPDATE {$set}";
        }

        if ($this->query($sql)) {
            return $this->lastId();
        }

        return false;
    }

    /**
     * Выполняет запрос DELETE
     * @param string $table_name Таблица
     * @param string $where Критерии запроса
     * @return boolean
     */
    public function delete(string $table_name, string $where) {
        $where = str_replace('i.', '', $where);
        return $this->query("DELETE FROM {#}{$table_name} WHERE {$where}");
    }

//============================================================================//
//============================================================================//

    /**
     * Возвращает массив со всеми строками полученными после запроса
     * @param string $table_name
     * @param string $where
     * @param string $fields
     * @param string $order
     * @return boolean|array
     */
    public function getRows($table_name, $where = '1', $fields = '*', $order = 'id ASC', $quiet = false) {

        $sql = "SELECT {$fields} FROM {#}{$table_name} WHERE {$where} ORDER BY {$order}";

        $result = $this->query($sql, false, $quiet);

        if (!$this->mysqli->errno) {
            $data = $this->fetchAll($result);
            $this->freeResult($result);
            return $data;
        } else {
            return false;
        }
    }

    /**
     * Возвращает массив с одной строкой из базы
     * @param string $table
     * @param string $where
     * @param string $fields
     * @param string $order
     * @return boolean|array
     */
    public function getRow($table, $where = '1', $fields = '*', $order = '') {
        $sql = "SELECT {$fields} FROM {#}{$table} WHERE {$where}";
        if ($order) {
            $sql .= " ORDER BY {$order}";
        }
        $sql .= " LIMIT 1";
        $result = $this->query($sql);
        if ($result) {
            $data = $this->fetchAssoc($result);
            $this->freeResult($result);
            return $data;
        } else {
            return false;
        }
    }

//============================================================================//
//============================================================================//

    /**
     * Возвращает одно поле из таблицы в базе
     *
     * @param string $table
     * @param string $where
     * @param string $field
     * @param string $order
     * @return mixed
     */
    public function getField($table, $where, $field, $order = '') {

        $row = $this->getRow($table, $where, $field, $order);

        if (!$row) { return false; }

        return array_key_exists($field, $row) === true ? $row[$field] : false;
    }

    public function getFields($table, $where, $fields = '*', $order = '') {
        return $this->getRow($table, $where, $fields, $order);
    }

//============================================================================//
//============================================================================//

    /**
     * Возвращает количество строк выведенных запросом
     * @param string $table
     * @param string $where
     * @param integer $limit
     * @return boolean|integer
     */
    public function getRowsCount($table, $where = '1', $limit = false) {
        $sql = "SELECT COUNT(1) FROM {#}$table WHERE $where";
        if ($limit) {
            $sql .= " LIMIT {$limit}";
        }
        $result = $this->query($sql);
        if ($result) {
            $row   = $this->fetchRow($result);
            $count = $row[0];
            $this->freeResult($result);
            return $count;
        } else {
            return false;
        }
    }

//============================================================================//
//============================================================================//

    /**
     * Расставляет правильные порядковые номера (ordering) у элементов NS
     * @param string $table
     */
    public function reorderNS($table) {

        $sql    = "SELECT * FROM {#}{$table} ORDER BY ns_left";
        $result = $this->query($sql);

        if ($this->numRows($result)) {
            $level = [];
            while ($item  = $this->fetchAssoc($result)) {
                if (isset($level[$item['ns_level']])) {
                    $level[$item['ns_level']] += 1;
                } else {
                    $level[] = 1;
                }
                $this->query("UPDATE {$table} SET ordering = " . $level[$item['ns_level']] . " WHERE id=" . $item['id']);
            }
        }

        $this->freeResult($result);
    }

//============================================================================//
//============================================================================//

    public function createTable($table_name, $structure, $engine = 'MYISAM') {

        $sql = "CREATE TABLE IF NOT EXISTS `{#}{$table_name}` (\n";

        $fcount = 0;
        $ftotal = count($structure);

        $indexes = $fulltext = $unique = $indexes_created = [];

        foreach ($structure as $name => $field) {

            $fcount++;
            $sep = ($fcount === $ftotal) ? "\n" : ",\n";

            $default  = (!isset($field['default']) ? 'NULL' : "NOT NULL DEFAULT '{$field['default']}'");
            $unsigned = (!isset($field['unsigned']) ? '' : 'UNSIGNED');

            // обычный индекс
            if (isset($field['index'])) {

                if ($field['index'] === true) {
                    $indexes[$name] = array($name);
                } else if (is_string($field['index'])) {
                    $indexes[$field['index']][$field['composite_index']] = $name;
                } else if (is_array($field['index'])) {
                    foreach ($field['index'] as $k => $i_name) {
                        $indexes[$i_name][$field['composite_index'][$k]] = $name;
                    }
                }
            }
            // уникальный индекс
            if (isset($field['unique'])) {
                $unique[] = $name;
            }
            // полнотекстовый индекс
            if (isset($field['fulltext'])) {

                if ($field['fulltext'] === true) {
                    $fulltext[$name] = array($name);
                }
            }

            switch ($field['type']) {

                case 'primary':
                    $sql .= "\t`{$name}` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY{$sep}";
                    break;

                case 'bool':
                    $sql .= "\t`{$name}` tinyint(1) UNSIGNED {$default}{$sep}";
                    break;

                case 'timestamp':
                    $current = (isset($field['default_current']) && $field['default_current'] == true) ? "NOT NULL DEFAULT CURRENT_TIMESTAMP" : 'NULL';
                    $sql     .= "\t`{$name}` TIMESTAMP {$current}{$sep}";
                    break;

                case 'tinyint':
                    if (!isset($field['size'])) {
                        $field['size'] = 4;
                    }
                    $sql .= "\t`{$name}` TINYINT( {$field['size']} ) {$unsigned} {$default}{$sep}";
                    break;

                case 'int':
                    if (!isset($field['size'])) {
                        $field['size'] = 11;
                    }
                    $sql .= "\t`{$name}` INT( {$field['size']} ) {$unsigned} {$default}{$sep}";
                    break;

                case 'varchar':
                    if (!isset($field['size'])) {
                        $field['size'] = 255;
                    }
                    $sql .= "\t`{$name}` VARCHAR( {$field['size']} ) {$default}{$sep}";
                    break;

                case 'text':
                    $sql .= "\t`{$name}` TEXT NULL{$sep}";
                    break;

                case 'set':
                    $values = array_map(function ($item) {
                        return '"' . $item . '"';
                    }, $field['items']);
                    $values = implode(',', $values);
                    $sql    .= "\t`{$name}` SET ({$values}) {$default}{$sep}";
                    break;

                default: break;
            }
        }

        $sql .= ") ENGINE={$engine} DEFAULT CHARSET={$this->options['db_charset']}";

        $this->query($sql);

        foreach ($indexes as $index_name => $fields) {

            if (in_array($index_name, $indexes_created)) {
                continue;
            }

            $this->addIndex($table_name, $fields, $index_name);

            $indexes_created[] = $index_name;
        }

        foreach ($unique as $field) {

            if (in_array($field, $indexes_created)) {
                continue;
            }

            $this->addIndex($table_name, $field, $field, 'UNIQUE');

            $indexes_created[] = $field;
        }

        foreach ($fulltext as $index_name => $fields) {

            if (in_array($index_name, $indexes_created)) {
                continue;
            }

            $this->addIndex($table_name, $fields, $index_name, 'FULLTEXT');

            $indexes_created[] = $index_name;
        }

    }

//============================================================================//
//============================================================================//

    /**
     * @todo вынести все структуры таблиц из кода в отдельные файлы-конфиги
     * @param string $table_name
     * @return boolean
     */
    public function createCategoriesTable($table_name) {

        $sql = "CREATE TABLE `{#}{$table_name}` (
                  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                  `parent_id` int(11) UNSIGNED DEFAULT NULL,
                  `title` varchar(200) NULL DEFAULT NULL,
                  `description` text NULL DEFAULT NULL,
                  `slug` varchar(255) NULL DEFAULT NULL,
                  `slug_key` varchar(255) NULL DEFAULT NULL,
                  `seo_keys` varchar(256) DEFAULT NULL,
                  `seo_desc` varchar(256) DEFAULT NULL,
                  `seo_title` varchar(256) DEFAULT NULL,
                  `seo_h1` varchar(256) DEFAULT NULL,
                  `ordering` int(11) UNSIGNED DEFAULT NULL,
                  `ns_left` int(11) UNSIGNED DEFAULT NULL,
                  `ns_right` int(11) UNSIGNED DEFAULT NULL,
                  `ns_level` int(11) UNSIGNED DEFAULT NULL,
                  `ns_differ` varchar(32) NOT NULL DEFAULT '',
                  `ns_ignore` tinyint(4) UNSIGNED NOT NULL DEFAULT '0',
                  `allow_add` text,
                  `is_hidden` tinyint(1) UNSIGNED DEFAULT NULL,
                  `cover` tinytext,
                  PRIMARY KEY (`id`),
                  KEY `slug` (`slug`),
                  KEY `parent_id` (`parent_id`,`ns_left`),
                  KEY `ns_left` (`ns_level`,`ns_right`,`ns_left`),
                  KEY `ordering` (`ordering`)
                ) ENGINE={$this->options['db_engine']} DEFAULT CHARSET={$this->options['db_charset']}";

        $this->query($sql);

        $this->nestedSets->setTable($table_name);
        $this->nestedSets->addRootNode();

        return true;

    }

    public function createCategoriesBindsTable($table_name) {

        $sql = "CREATE TABLE `{#}{$table_name}` (
                `item_id` int(11) UNSIGNED DEFAULT NULL,
                `category_id` int(11) UNSIGNED DEFAULT NULL,
                KEY `item_id` (`item_id`),
                KEY `category_id` (`category_id`)
            ) ENGINE={$this->options['db_engine']} DEFAULT CHARSET={$this->options['db_charset']}";

        $this->query($sql);

        return true;
    }

//============================================================================//
//============================================================================//

    /**
     * Возвращает все названия полей для таблицы
     *
     * @param string $table_name Название таблицы
     * @param bool $use_cache Использовать кэшированный результат списка ячеек БД
     * @return array
     */
    public function getTableFields($table_name, $use_cache = true) {

        if($use_cache && isset($this->table_fields[$table_name])){
            return $this->table_fields[$table_name];
        }

        $result = $this->query("SHOW COLUMNS FROM `{#}{$table_name}`");

        $fields = [];

        while($data = $this->fetchAssoc($result)){
            $fields[] = $data['Field'];
        }

        $this->table_fields[$table_name] = $fields;

        return $fields;
    }

    /**
     * Возвращает названия полей и их типы для таблицы
     *
     * @param string $table_name Название таблицы
     * @return array
     */
    public function getTableFieldsTypes($table_name) {

        $result = $this->query("SELECT DATA_TYPE, COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE table_schema = '{$this->options['db_base']}' AND table_name = '{#}{$table_name}'");

        $fields = [];

        while($data = $this->fetchAssoc($result)){
            $fields[$data['COLUMN_NAME']] = $data['DATA_TYPE'];
        }

        return $fields;
    }

    /**
     * Переименование таблицы
     *
     * @param string $table_name_from Какую таблицу переименовываем
     * @param string $table_name_to Имя новой таблицы
     * @param boolean $overwrite Перезаписать новую таблицу, если существует
     * @return boolean
     */
    public function renameTable($table_name_from, $table_name_to, $overwrite = false) {

        if(!$this->isTableExists($table_name_to)){

            return $this->query("RENAME TABLE `{#}{$table_name_from}` TO `{#}{$table_name_to}`");
        }

        if(!$overwrite){
            return false;
        }

        $tmp_table = $table_name_to . '_renamed';

        $result = $this->query("RENAME TABLE `{#}{$table_name_to}` TO `{#}{$tmp_table}`, `{#}{$table_name_from}` TO `{#}{$table_name_to}`");

        $this->dropTable($tmp_table);

        return $result;
    }

    /**
     * Удаляет таблицу
     *
     * @param string $table_name Название таблицы
     * @return boolean
     */
    public function dropTable($table_name) {
        return $this->query("DROP TABLE IF EXISTS `{#}{$table_name}`");
    }

    /**
     * Очищает таблицу
     *
     * @param string $table_name Название таблицы
     * @return boolean
     */
    public function truncateTable($table_name) {
        return $this->query("TRUNCATE TABLE `{#}{$table_name}`");
    }

    /**
     * Проверяет, что таблица существует
     *
     * @param string $table_name Название таблицы
     * @return boolean
     */
    public function isTableExists($table_name) {

        static $tables = null;

        if ($tables === null) {

            $result = $this->query('show tables');

            $tables = [];

            while ($data = $this->fetchRow($result)) {
                $tables[] = $data[0];
            }
        }

        $table_name = $this->replacePrefix('{#}' . $table_name);

        return in_array($table_name, $tables, true);
    }

    /**
     * Удаляет ячейку таблицы
     *
     * @param string $table_name Название таблицы
     * @param string $field_name Имя ячейки таблицы
     * @return boolean
     */
    public function dropTableField($table_name, $field_name) {
        return $this->query("ALTER TABLE `{#}{$table_name}` DROP `{$field_name}`");
    }

    /**
     * Добавляет ячейку таблицы
     *
     * @param string $table_name Название таблицы
     * @param string $field_name Имя ячейки таблицы
     * @param string $sql Часть SQL выражения, определяющее тип ячейки
     * @return boolean
     */
    public function addTableField($table_name, $field_name, $sql) {

        if ($this->isFieldExists($table_name, $field_name, false)) {
            return false;
        }

        return $this->query("ALTER TABLE `{#}{$table_name}` ADD `{$field_name}` {$sql}");
    }

    /**
     * Проверяет, что значение поля уникально в таблице
     *
     * @param string $table_name Название таблицы
     * @param string $field_name Имя ячейки таблицы
     * @param mixed $value Проверяемое значение
     * @param integer $exclude_row_id Значение ID записи, которую нужно исключить при проверке
     * @return boolean
     */
    public function isFieldUnique($table_name, $field_name, $value, $exclude_row_id = false) {

        $value = $this->escape(trim($value));

        $where = "(`{$field_name}` = '{$value}')";

        if ($exclude_row_id) {
            $where .= " AND (id <> '{$exclude_row_id}')";
        }

        return !(bool) $this->getRowsCount($table_name, $where, 1);
    }

    /**
     * Проверяет наличие ячейки в таблице
     *
     * @param string $table_name Название таблицы
     * @param string $field_name Имя ячейки таблицы
     * @param bool $use_cache Использовать кэшированный результат списка ячеек БД
     * @return bool
     */
    public function isFieldExists($table_name, $field_name, $use_cache = true) {

        $table_fields = $this->getTableFields($table_name, $use_cache);

        return in_array($field_name, $table_fields, true);
    }

//============================================================================//
//============================================================================//
    /**
     * Возвращает поля, участвующие в индексе или false, если индекса нет
     * если индекс составной, то поля будут упорядочены в массиве как в индексе
     *
     * @param string $table Название таблицы без префикса
     * @param string $index_name Название индекса
     * @return array|boolean
     */
    public function getIndex(string $table, string $index_name) {

        $result = $this->query("SHOW INDEX FROM  `{#}{$table}` WHERE `Key_name` =  '{$index_name}'");

        if ($this->numRows($result)) {
            $fields = [];
            while ($i = $this->fetchAssoc($result)) {
                $fields[] = $i['Column_name'];
            }
            return $fields;
        } else {
            return false;
        }
    }

    /**
     * Возвращает все индексы таблицы
     *
     * @param string $table Название таблицы без префикса
     * @param ?string $index_type Тип индекса
     * @param bool $with_type Возвращать вместе с типом индекса
     * @return array
     */
    public function getTableIndexes(string $table, $index_type = null) {

        $sql = "SHOW INDEX FROM `{#}{$table}`";
        if ($index_type) {
            $sql .= " WHERE `Index_type` = '{$index_type}'";
        }

        $result = $this->query($sql);

        if ($this->numRows($result)) {

            $indexes = [];

            while ($i = $this->fetchAssoc($result)) {
                $indexes[$i['Key_name']]['fields'][] = $i['Column_name'];
                $indexes[$i['Key_name']]['type'] = $i['Index_type'];
            }

            return $indexes;
        }

        return [];
    }

    /**
     * Проверяет, есть ли указанный индекс в таблице
     *
     * @param string $table Название таблицы без префикса
     * @param string $index_name Название индекса
     * @return boolean
     */
    public function isIndexExists(string $table, string $index_name) {
        return $this->getIndex($table, $index_name) !== false;
    }

    /**
     * Удаляет индекс из таблицы, если он там есть
     *
     * @param string $table Название таблицы без префикса
     * @param string $index_name Название индекса
     * @return boolean
     */
    public function dropIndex(string $table, string $index_name) {
        if($this->isIndexExists($table, $index_name)){
            return $this->query("ALTER TABLE `{#}{$table}` DROP INDEX `{$index_name}`");
        }
        return false;
    }

    /**
     * Удаляет поле из всех индексов
     *
     * @param string $table Название таблицы без префикса
     * @param string $field_name Имя поля
     * @param type $index_type Тип индекса
     * @return void
     */
    public function dropFieldFromIndex(string $table, string $field_name, $index_type = null) {

        $indexes = $this->getTableIndexes($table, $index_type, true);

        foreach ($indexes as $name => $fields) {

            $key = array_search($field_name, $fields['fields']);

            if ($key !== false) {

                unset($fields['fields'][$key]);

                $this->dropIndex($table, $name);

                if ($fields['fields']) {
                    $this->addIndex($table, $fields['fields'], $name, $fields['type']);
                }
            }
        }

        return;
    }

    /**
     * Добавляет индекс к таблице
     *
     * @param string $table Название таблицы без префикса
     * @param array|string $fields Поле или поля, участвующие в индексе
     * @param string $index_name Название индекса. Если не передано, название будет по последнему элементу
     * @param string $index_type Тип индекса
     * @param bool $force Пересоздать, если существует
     * @return bool FALSE если индекс с таким названием уже есть
     */
    public function addIndex(string $table, $fields, $index_name = '', $index_type = 'INDEX', $force = false) {

        if (is_string($fields)) {
            $fields = [$fields];
        }

        if (!$index_name) {
            $index_name = end($fields);
        }

        if ($this->isIndexExists($table, $index_name)) {

            if ($force) {
                $this->query("ALTER TABLE `{#}{$table}` DROP INDEX `{$index_name}`");
            } else {
                return null;
            }
        }

        ksort($fields);

        $fields_str = '`' . implode('`, `', $fields) . '`';

        return $this->query("ALTER TABLE `{#}{$table}` ADD {$index_type} `{$index_name}` ({$fields_str})", false, true);
    }

//============================================================================//
//============================================================================//

    /**
     * Быстрый импорт SQL-дампа через mysqli->multi_query
     * Оптимально для файлов до 10-15 МБ
     *
     * @param string $file Путь к SQL-файлу
     * @param string $delimiter @deprecated Не используется
     * @return ?bool NULL если файл пустой
     */
    public function importDump(string $file, string $delimiter = ';') {

        if (!$this->ready()) {
            return false;
        }

        clearstatcache();

        if (!is_readable($file)) {
            return false;
        }

        $sql = file_get_contents($file);
        if ($sql === false) {
            return false;
        }

        if (trim($sql) === '') {
            return null;
        }

        $engine  = $this->options['db_engine'];
        $charset = $this->options['db_charset'];

        // Регулярное выражение для поиска ENGINE=... или CHARSET=...
        $pattern = '/(ENGINE\s*=\s*\w+|CHARSET\s*=\s*\w+)/i';

        $sql = preg_replace_callback($pattern, function ($matches) use ($engine, $charset) {
            if (strpos($matches[0], 'ENGINE') === 0) {
                return 'ENGINE=' . $engine;
            }
            if (strpos($matches[0], 'CHARSET') === 0) {
                return 'CHARSET=' . $charset;
            }
            return $matches[0];
        }, $sql);

        if ($sql === null) {
            return false;
        }

        $sql = $this->replacePrefix($sql);

        // Отправка всех запросов через multi_query
        if (!$this->mysqli->multi_query($sql)) {
            error_log('Multi-query execution failed: ' . $this->mysqli->error);
            return false;
        }

        // Без этого следующий запрос может упасть с ошибкой "Commands out of sync".
        do {
            if ($result = $this->mysqli->store_result()) {
                $result->free();
            }
        } while ($this->mysqli->more_results() && $this->mysqli->next_result());

        if ($this->mysqli->error) {
            error_log('SQL Error in multi_query: ' . $this->mysqli->error);
            return false;
        }

        return true;
    }

}
