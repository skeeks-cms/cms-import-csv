<?php
/**
 * @author Semenov Alexander <semenov@skeeks.com>
 * @link http://skeeks.com/
 * @copyright 2010 SkeekS (СкикС)
 * @date 29.08.2016
 */

namespace skeeks\cms\importCsv;

use skeeks\cms\backend\widgets\SelectModelDialogStorageFileSrcWidget;
use skeeks\cms\import\ImportHandler;
use skeeks\cms\importCsv\models\ImportTaskCsv;
use skeeks\cms\importCsv\widgets\ImportCsvWidget;
use yii\helpers\FileHelper;
use yii\helpers\Url;
use yii\httpclient\Client;
use yii\widgets\ActiveForm;

/**
 * @property string  $csvDelimetr
 * @property array   $csvColumns
 * @property int     $csvTotalRows
 * @property int     $startRow
 * @property int     $endRow
 * @property int     $totalTask
 * @property int     $totalSteps
 *
 * @property string  $rootFilePath
 * @property boolean $isFileExists
 *
 * Class CsvHandler
 *
 * @package skeeks\cms\importCsv\handlers
 */
abstract class ImportCsvHandler extends ImportHandler
{
    const CSV_TYPE_FIXED = 'fixed';          //фиксированная ширина полей
    const CSV_TYPE_DELIMETR = 'delimetr';       //с разделителями - поля разделяются специальным символом

    const CSV_DELIMETR_TZP = 'TZP';                 //точка с запятой
    const CSV_DELIMETR_ZPT = 'ZPT';                 //запятая
    const CSV_DELIMETR_TAB = 'TAB';                 //табуляция
    const CSV_DELIMETR_SPS = 'SPS';                 //пробел
    const CSV_DELIMETR_OTHER = 'OTHER';             //другой

    const CSV_CHARSET_UTF8 = 'UTF-8';             //другой
    const CSV_CHARSET_WINDOWS1251 = 'windows-1251';             //другой

    /**
     * @var string
     */
    public $id;

    /**
     * @var string
     */
    public $csv_type = self::CSV_TYPE_DELIMETR;

    /**
     * @var string
     */
    public $csv_delimetr_type = self::CSV_DELIMETR_TZP;

    /**
     * @var string
     */
    public $csv_source_charset = self::CSV_CHARSET_UTF8;

    /**
     * @var string
     */
    public $file_path = '';

    /**
     * @var string
     */
    public $csv_delimetr_other = ";";

    public $csv_start_row = 1;
    public $csv_end_row = '';
    public $step = 20;


    public function getAvailableFields()
    {
        return ['' => ' - '];
    }


    /**
     * @var string
     */
    public $name = 'Name';

    /**
     * @var string
     */
    public $description = '';

    /**
     * Доступные кодировки
     * @return array
     */
    static public function getCsvCharsets()
    {
        return [
            self::CSV_CHARSET_UTF8        => self::CSV_CHARSET_UTF8,
            self::CSV_CHARSET_WINDOWS1251 => self::CSV_CHARSET_WINDOWS1251,
        ];
    }

    /**
     * Типы
     * @return array
     */
    static public function getCsvTypes()
    {
        return [
            self::CSV_TYPE_DELIMETR => 'С разделителями - поля разделяются специальным символом',
            self::CSV_TYPE_FIXED    => 'Фиксированная ширина полей',
        ];
    }

    /**
     * @return array
     */
    static public function getCsvDelimetrTypes()
    {
        return [
            self::CSV_DELIMETR_TZP   => 'Точка с запятой',
            self::CSV_DELIMETR_ZPT   => 'Запятая',
            self::CSV_DELIMETR_TAB   => 'Табуляция',
            self::CSV_DELIMETR_SPS   => 'Пробел',
            self::CSV_DELIMETR_OTHER => 'Другой',
        ];
    }

    /**
     * @return string
     */
    public function getCsvDelimetr()
    {
        $delimetr = ';';
        if ($this->csv_delimetr_type == static::CSV_DELIMETR_TZP) {
            $delimetr = ';';
        } else if ($this->csv_delimetr_type == static::CSV_DELIMETR_ZPT) {
            $delimetr = ',';
        } else if ($this->csv_delimetr_type == static::CSV_DELIMETR_TAB) {
            $delimetr = "\t";
        } else if ($this->csv_delimetr_type == static::CSV_DELIMETR_SPS) {
            $delimetr = ' ';
        } else if ($this->csv_delimetr_type == static::CSV_DELIMETR_OTHER) {
            $delimetr = $this->csv_delimetr_other;
        }

        return $delimetr;
    }

    public function rules()
    {
        return [
            ['file_path', 'required'],
            ['file_path', 'string'],
            ['file_path', function ($attribute) {
                if (($error = $this->filePathError()) !== null) {
                    $this->addError($attribute, $error);
                }
            }],

            ['csv_type', 'required'],
            ['csv_type', 'string'],
            ['csv_type', 'default', 'value' => self::CSV_TYPE_DELIMETR],

            ['csv_delimetr_type', 'default', 'value' => self::CSV_DELIMETR_TZP],
            ['csv_delimetr_type', 'required'],
            ['csv_delimetr_type', 'string'],

            ['csv_source_charset', 'string'],

            ['csv_start_row', 'integer'],
            ['csv_end_row', 'integer'],

            ['step', 'integer'],
            ['step', 'required'],

            ['csv_delimetr_other', 'string'],
            [
                'csv_delimetr_other',
                'required',
                'when' => function (self $model) {
                    return $model->csv_delimetr_type == self::CSV_DELIMETR_OTHER;
                },
            ],
        ];
    }

    public function attributeLabels()
    {
        return [
            'csv_type'           => \Yii::t('skeeks/importCsv', 'CSV type'),
            'csv_delimetr_type'  => \Yii::t('skeeks/importCsv', 'CSV type separator'),
            'csv_delimetr_other' => \Yii::t('skeeks/importCsv', 'Another separator'),
            'csv_source_charset' => \Yii::t('skeeks/importCsv', 'Encoding the source file'),
            'csv_start_row'      => \Yii::t('skeeks/importCsv', 'Start import from line'),
            'csv_end_row'        => \Yii::t('skeeks/importCsv', 'Finish the import on the line'),
            'step'               => \Yii::t('skeeks/importCsv', 'Import step'),
            'file_path'          => \Yii::t('skeeks/importCsv', 'The path to the file import CSV'),
        ];
    }

    /**
     * @return array
     */
    public function getCsvColumnsData($startRow = 0, $endRow = 10)
    {
        $result = [];

        $handle = fopen($this->rootFilePath, "r");

        $counter = 0;
        $realCounter = $startRow;

        while (($data = fgetcsv($handle, 0, $this->csvDelimetr)) !== false) {
            if ($counter >= $startRow && $counter <= $endRow) {
                if (\Yii::$app->charset != $this->csv_source_charset) {
                    $encodedData = [];
                    foreach ($data as $row) {
                        try {
                            $row = iconv($this->csv_source_charset, \Yii::$app->charset, (string) $row);
                        } catch (\Exception $exception) {
                            
                        }
                        
                        $encodedData[] = $row;
                    }

                    $data = $encodedData;
                }

                $result[$realCounter] = $data;
                $realCounter++;
            }

            if ($counter > $endRow) {
                break;
            }

            $counter++;
        }

        return $result;
    }

    /**
     * @return int
     */
    public function getCsvTotalRows()
    {
        $counter = 0;

        $handle = fopen($this->rootFilePath, "r");

        while (($data = fgetcsv($handle, 0, $this->csvDelimetr)) !== false) {
            $counter++;
        }

        return $counter;
    }

    /**
     * @return int
     */
    public function getStartRow()
    {
        if ($this->csv_start_row) {
            return (int)$this->csv_start_row;
        }

        return 1;
    }

    /**
     * @return int
     */
    public function getEndRow()
    {
        if ($this->csv_end_row) {
            return (int)$this->csv_end_row;
        }

        return $this->csvTotalRows;
    }

    /**
     * @return int
     */
    public function getTotalTask()
    {
        return $this->endRow - $this->startRow;
    }

    /**
     * @return float
     */
    public function getTotalSteps()
    {
        return (int)round($this->totalTask / (int)$this->step) + 1;
    }

    protected $_root_file_path = null;

    /**
     * Extensions of a file on this site that may be read as the import source.
     */
    const LOCAL_FILE_EXTENSIONS = ['csv', 'txt', 'tsv'];

    /**
     * @var bool allow a source address that leads to this server or a private network
     * (a local stand, a file exchange inside the network). Set by code only.
     */
    public static $allowPrivateSourceHosts = false;

    /**
     * Why the source from the task settings cannot be read, or null.
     *
     * A file of this site: a path from the web root (`/uploads/.../file.csv`) that stays
     * inside it and names a data file — otherwise the preview of the task would show any
     * file the web process can read (`/../config/common/params.php`).
     * A remote file: http or https only, and not an address of this server or of a private network.
     * Redirects of the remote server are not checked.
     *
     * @return string|null
     */
    public function filePathError()
    {
        $path = $this->file_path;
        if (!is_string($path) || $path === '') {
            return 'Укажите путь к файлу импорта.';
        }
        if (strpos($path, "\0") !== false || preg_match('/[\x00-\x1F]/', $path)) {
            return 'Путь к файлу содержит недопустимые символы.';
        }

        if (Url::isRelative($path)) {
            if ($path[0] !== '/' || strpos($path, '\\') !== false || strpos($path, ':') !== false) {
                return 'Путь к файлу на сайте должен начинаться с «/», например /uploads/import/file.csv.';
            }
            $current = \Yii::getAlias('@webroot');
            clearstatcache(true);
            foreach (explode('/', substr($path, 1)) as $segment) {
                if ($segment === '' || $segment[0] === '.') {
                    return 'Путь к файлу не может содержать «..», «//» и имена, начинающиеся с точки.';
                }
                $current .= '/' . $segment;
                if (is_link($current)) {
                    return 'Путь к файлу импорта не должен содержать символических ссылок.';
                }
            }
            if (!in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), static::LOCAL_FILE_EXTENSIONS, true)) {
                return 'Файл импорта должен иметь расширение: '.implode(', ', static::LOCAL_FILE_EXTENSIONS).'.';
            }
            return null;
        }

        $scheme = strtolower((string)parse_url($path, PHP_URL_SCHEME));
        $host = (string)parse_url($path, PHP_URL_HOST);
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return 'Адрес файла должен начинаться с http:// или https://.';
        }
        if (!static::$allowPrivateSourceHosts) {
            $host = trim($host, '[]');
            $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
            foreach ($ips as $ip) {
                if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return 'Адрес файла ведёт на этот сервер или во внутреннюю сеть.';
                }
            }
        }

        return null;
    }

    /**
     * @return bool|string
     */
    public function getRootFilePath()
    {
        if (($error = $this->filePathError()) !== null) {
            throw new \yii\base\InvalidConfigException($error);
        }
        if (Url::isRelative($this->file_path)) {
            return \Yii::getAlias('@webroot') . $this->file_path;
        }

        if ($this->_root_file_path === null) {
            $tmpFile = \Yii::getAlias('@runtime/import-csv/'.md5($this->file_path).'.csv');
            //Если существует временный файл
            if (file_exists($tmpFile)) {
                //Если временный файл создан менее 5 минут назад, то можно использовать этот файл
                if (time() - filectime($tmpFile) <= 60 * 60 * 5) {
                    $this->_root_file_path = $tmpFile;
                    return $tmpFile;
                }
            }

            //Если файл вообще существует и он еще не скачивался
            if ($this->isFileExists) {
                $runtimeDir = \Yii::getAlias('@runtime/import-csv/');
                FileHelper::createDirectory($runtimeDir);

                $client = new Client();
                $response = $client->createRequest()
                    ->setUrl($this->file_path)
                    ->send();

                if ($response->isOk) {
                    $this->_root_file_path = $tmpFile;

                    $fp = fopen($this->_root_file_path, "w"); // ("r" - считывать "w" - создавать "a" - добовлять к тексту),мы создаем файл
                    fwrite($fp, $response->content);
                    fclose($fp);
                } else {
                    print_r($response->content);die;
                }
            }
        }

        return $this->_root_file_path;
    }

    /**
     * @param ActiveForm $form
     */
    public function renderConfigForm(ActiveForm $form)
    {
        $this->renderCsvConfigForm($form);
    }

    public function getIsFileExists()
    {
        if (!$this->file_path) {
            return false;
        }

        if ($this->filePathError() !== null) {
            return false;
        }

        try {
            if (Url::isRelative($this->file_path)) {
                if ($this->rootFilePath && file_exists($this->rootFilePath)) {
                    return true;
                }
            } else {
                
                $client = new Client();
                $request = $client->createRequest()
                    ->addHeaders(['user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'])
                    ->setUrl($this->file_path)
                    ->setOptions(['maxRedirects' => 2])
                    ;
                
                $response = $request->send();
    
                if ($response->isOk) {
                    return true;
                } else {
                    /*var_dump($request->url);
                    var_dump($response->content);
                    die;*/
                }
            }
        } catch (\Exception $exception) {
            return false;
        }
        

        return false;
    }

    /**
     * @param ActiveForm $form
     */
    public function renderCsvConfigForm(ActiveForm $form)
    {
        echo $form->field($this, 'file_path')->widget(
            SelectModelDialogStorageFileSrcWidget::class,
            [
                'visibleInput' => true,
                'options'     => [
                    'data-form-reload' => 'true',
                ],
            ]
        );

        if ($this->file_path && !$this->isFileExists) {
            $widget = \yii\bootstrap\Alert::begin([
                'options' => [
                    'class' => 'alert-danger',
                ],
            ]);
            echo $this->filePathError() ?: \Yii::t('skeeks/import', 'Путь к файлу csv задан неверно или файл не существует по указанному пути');
            $widget::end();
        } else {
            echo $form->field($this, 'csv_type')->label(false)->radioList(static::getCsvTypes(), ['data-form-reload' => 'true']);

            if ($this->csv_type == static::CSV_TYPE_DELIMETR) {
                echo $form->field($this, 'csv_delimetr_type')->label(false)->radioList(static::getCsvDelimetrTypes(), ['data-form-reload' => 'true']);
            }

            echo $form->field($this, 'csv_source_charset')->listBox(static::getCsvCharsets(), ['data-form-reload' => 'true', 'size' => 1]);

            if ($this->csv_delimetr_type == static::CSV_DELIMETR_OTHER) {
                echo $form->field($this, 'csv_delimetr_other')->textInput(['size' => 5]);
            }

            echo "<div class='row'><div class='col-md-3'>";
            echo $form->field($this, 'csv_start_row');
            echo "</div><div class='col-md-3'>";
            echo $form->field($this, 'csv_end_row');
            echo "</div><div class='col-md-3'>";
            echo $form->field($this, 'step');
            echo "</div></div>";
        }
    }

    /**
     * @param ActiveForm $form
     */
    public function renderWidget(ActiveForm $form)
    {
        echo ImportCsvWidget::widget([
            'activeForm' => $form,
        ]);
    }


}
