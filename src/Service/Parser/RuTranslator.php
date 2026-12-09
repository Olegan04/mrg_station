<?php

namespace App\Service\Parser;

/**
 * Перевод на русский названий секций и параметров из ini-файлов станций.
 * Оригинальный ключ сохраняется (показывается как подсказка/дубль),
 * чтобы можно было сверяться с сырыми данными.
 */
class RuTranslator
{
    private const SECTIONS = [
        'MGR Parameters'              => 'Параметры станции (телеметрия)',
        'mgr.conf'                    => 'Конфигурация регистратора',
        'sch.conf'                    => 'Конфигурация каналов измерений',
        'freq.conf'                   => 'Таблица частот фильтров',
        'modem.conf'                  => 'Конфигурация модема',
        'Channel Schematic Parameters' => 'Параметры каналов (схема)',
    ];

    private const KEYS = [
        // MGR Parameters
        'Modem Software Version'   => 'Версия ПО модема',
        'Modem Location'           => 'Расположение модема',
        'Connection Time'          => 'Время соединения',
        'Sygnal Quality'           => 'Качество сигнала',
        'Signal Quality'           => 'Качество сигнала',
        'Main voltage (V)'         => 'Основное напряжение, В',
        'Main Voltage (mV)'        => 'Основное напряжение, мВ',
        'Device temperature (C)'   => 'Температура прибора, °C',
        'GSM sygnal quality'       => 'Качество сигнала GSM',
        'GSM signal quality'       => 'Качество сигнала GSM',
        'Balance'                  => 'Баланс счёта (SMS-ответ оператора)',
        'Current time'             => 'Текущее время станции',
        'Ask Period of Channels (sec.)' => 'Период опроса каналов, с',
        'Data Record Length (bytes)'    => 'Длина записи данных, байт',
        'SNTP Server Time'         => 'Время SNTP-сервера',
        'Modem Time'               => 'Время модема',
        // mgr.conf
        'Measurement Mode'         => 'Режим измерений',
        'Exchange Period'          => 'Период передачи данных, с',
        'Ask Period'               => 'Период опроса, с',
        'Modem Enabled'            => 'Модем включён',
        'Beep Enabled'             => 'Звуковой сигнал включён',
        'Pole Point Time'          => 'Время полюсной точки, с',
        'Autostart measurement'    => 'Автостарт измерений',
        'Number of channels'       => 'Число каналов',
        // sch.conf (H1/H2 обрабатываются подстановкой)
        'Gain Factor'              => 'Коэффициент усиления',
        'Reference Voltage'        => 'Опорное напряжение',
        'Virtual Ground Level'     => 'Уровень виртуальной земли',
        'Hysteresis Level'         => 'Уровень гистерезиса',
        'Filter Frequency'         => 'Частота фильтра, Гц',
        'Switch'                   => 'Переключатель',
        'Power Supply'             => 'Питание',
        'Temperature'              => 'Температура, °C',
        // modem.conf
        'HTTP_server'              => 'HTTP-сервер',
        'HTTP_port'                => 'HTTP-порт',
        'HTTP_authorization'       => 'HTTP-авторизация',
        'HTTP_remotedir'           => 'Удалённый каталог',
        'SNTP_server'              => 'SNTP-сервер',
        'SNTP_port'                => 'SNTP-порт',
        'GSM_operator'             => 'Оператор GSM',
    ];

    private const CHANNELS = [
        'H1 Channel (NS)' => 'Канал H1 (С–Ю)',
        'H2 Channel (WE)' => 'Канал H2 (З–В)',
        'E Channel'       => 'Канал E',
        'H1'              => 'Канал H1',
        'H2'              => 'Канал H2',
    ];

    public static function section(string $s): string
    {
        return self::SECTIONS[$s] ?? $s;
    }

    public static function key(string $k): string
    {
        // "H1 Gain Factor", "H1 Channel (NS) Gain Factor", "E Channel Reference Voltage" и т.п.
        foreach (self::CHANNELS as $en => $ru) {
            if (strpos($k, $en) === 0) {
                $rest = trim(substr($k, strlen($en)));
                return $ru . ' · ' . (self::KEYS[$rest] ?? $rest);
            }
        }
        return self::KEYS[$k] ?? $k;
    }
}
