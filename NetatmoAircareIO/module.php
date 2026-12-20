<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/common.php';
require_once __DIR__ . '/../libs/local.php';

class NetatmoAircareIO extends IPSModuleStrict
{
    use NetatmoAircare\StubsCommonLib;
    use NetatmoAircareLocalLib;

    private $oauthIdentifer = 'netatmo';

    private static $api_server = 'api.netatmo.com';

    private static $scopes = [
        'read_homecoach', // Luftqualität-Sensor
    ];

    // Token-Abfrage: HTTP-Timeout ist fest 30s
    private static $semaphoreTM = (30 + 1) * 1000;

    private $SemaphoreID;

    public function __construct(int $InstanceID)
    {
        parent::__construct($InstanceID);

        $this->CommonConstruct(__DIR__);

        $this->SemaphoreID = __CLASS__ . '_' . $InstanceID;
    }

    public function __destruct()
    {
        $this->CommonDestruct();
    }

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyBoolean('module_disable', false);

        if (defined('GRANT_PASSWORD')) {
            $this->RegisterPropertyString('Netatmo_User', '');
            $this->RegisterPropertyString('Netatmo_Password', '');
        }
        $this->RegisterPropertyString('Netatmo_Client', '');
        $this->RegisterPropertyString('Netatmo_Secret', '');

        $this->RegisterPropertyString('hook', '/hook/' . __CLASS__);

        $this->RegisterPropertyBoolean('register_webhook', false);
        $this->RegisterPropertyString('webhook_baseurl', '');

        $this->RegisterPropertyInteger('UpdateDataInterval', 5);

        $this->RegisterPropertyInteger('OAuth_Type', self::$CONNECTION_UNDEFINED);

        $this->RegisterPropertyBoolean('collectApiCallStats', true);

        $this->RegisterAttributeString('ApiRefreshToken', '');

        $this->RegisterAttributeString('UpdateInfo', json_encode([]));
        $this->RegisterAttributeString('ModuleStats', json_encode([]));

        $this->RegisterTimer('UpdateData', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "UpdateData", "");');

        $this->RegisterMessage(0, IPS_KERNELMESSAGE);
        $this->RegisterMessage(0, IPS_KERNELSHUTDOWN);
    }

    public function Destroy(): void
    {
        if (IPS_InstanceExists($this->InstanceID) == false) {
            $this->CommonCleanupHook();
            $this->CommonCleanupOAuth();
        }
        parent::Destroy();
    }

    private function CheckModuleConfiguration(): array
    {
        $r = [];

        $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
        switch ($oauth_type) {
            case self::$CONNECTION_UNDEFINED:
                $this->SendDebug(__FUNCTION__, '"connection_type" must be selected', 0);
                $r[] = $this->Translate('Connection type must be set');
                break;
            case self::$CONNECTION_DEVELOPER:
                if (defined('GRANT_PASSWORD')) {
                    $user = $this->ReadPropertyString('Netatmo_User');
                    if ($user == '') {
                        $this->SendDebug(__FUNCTION__, '"Netatmo_User" is needed', 0);
                        $r[] = $this->Translate('Username must be specified');
                    }
                    $password = $this->ReadPropertyString('Netatmo_Password');
                    if ($password == '') {
                        $this->SendDebug(__FUNCTION__, '"Netatmo_Password" is needed', 0);
                        $r[] = $this->Translate('Password must be specified');
                    }
                }
                $client_id = $this->ReadPropertyString('Netatmo_Client');
                if ($client_id == '') {
                    $this->SendDebug(__FUNCTION__, '"Netatmo_Client" is needed', 0);
                    $r[] = $this->Translate('Client-ID must be specified');
                }
                $client_secret = $this->ReadPropertyString('Netatmo_Secret');
                if ($client_secret == '') {
                    $this->SendDebug(__FUNCTION__, '"Netatmo_Secret" is needed', 0);
                    $r[] = $this->Translate('Client-Secret must be specified');
                }
                $hook = $this->ReadPropertyString('hook');
                if ($hook != '' && $this->HookIsUsed($hook)) {
                    $this->SendDebug(__FUNCTION__, '"hook" is already used', 0);
                    $r[] = $this->Translate('Webhook is already in use');
                }
                $register_webhook = $this->ReadPropertyBoolean('register_webhook');
                if ($register_webhook) {
                    if ($hook == '') {
                        $this->SendDebug(__FUNCTION__, '"hook" is empty', 0);
                        $r[] = $this->Translate('Webhook must be specified');
                    }
                    if ($this->GetWebhookBaseUrl() == '') {
                        $this->SendDebug(__FUNCTION__, '"webhook_baseurl" is not given', 0);
                        $r[] = $this->Translate('Neither the base URL is specified nor an active connect service is available');
                    }
                }
                break;
            case self::$CONNECTION_OAUTH:
                $this->SendDebug(__FUNCTION__, '"oauth_type" ' . $oauth_type . '(OAUTH) is not currently operational', 0);
                $r[] = $this->Translate('Connection type \'via IP-Symcon Connect\' is currently not operational');
                break;
            default:
                break;
        }

        return $r;
    }

    public function MessageSink(int $tstamp, int $senderID, int $message, array $data): void
    {
        parent::MessageSink($tstamp, $senderID, $message, $data);

        if ($message == IPS_KERNELMESSAGE && $data[0] == KR_READY) {
            $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
            if ($oauth_type == self::$CONNECTION_OAUTH) {
                $this->CommonRegisterOAuth($this->oauthIdentifer);
            }
            if ($oauth_type == self::$CONNECTION_DEVELOPER) {
                $hook = $this->ReadPropertyString('hook');
                if ($hook != '') {
                    $this->CommonRegisterHook($hook);
                }
            }
            $module_disable = $this->ReadPropertyBoolean('module_disable');
            if ($module_disable == false && $this->CheckStatus() != self::$STATUS_INVALID) {
                // registriert auch den Webhook (neuer Access-Token)
                $this->MaintainTimer('UpdateData', 1000);
            }
        }
        if ($message == IPS_KERNELSHUTDOWN) {
            $register_webhook = $this->ReadPropertyBoolean('register_webhook');
            if ($register_webhook && $this->GetBuffer('ApiAccessToken') != '') {
                $this->LogMessage('drop webhook', KL_NOTIFY);
                $this->DropWebhook();
            }
        }
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        $this->MaintainReferences();

        if ($this->CheckPrerequisites() != false) {
            $this->MaintainTimer('UpdateData', 0);
            $this->MaintainStatus(self::$IS_INVALIDPREREQUISITES);
            return;
        }

        if ($this->CheckUpdate() != false) {
            $this->MaintainTimer('UpdateData', 0);
            $this->MaintainStatus(self::$IS_UPDATEUNCOMPLETED);
            return;
        }

        if ($this->CheckConfiguration() != false) {
            $this->MaintainTimer('UpdateData', 0);
            $this->MaintainStatus(self::$IS_INVALIDCONFIG);
            return;
        }

        $vpos = 1000;
        $collectApiCallStats = $this->ReadPropertyBoolean('collectApiCallStats');
        $this->MaintainMedia('ApiCallStats', $this->Translate('API call statistics'), MEDIATYPE_DOCUMENT, '.txt', false, $vpos++, $collectApiCallStats);

        $module_disable = $this->ReadPropertyBoolean('module_disable');
        if ($module_disable) {
            $this->MaintainTimer('UpdateData', 0);
            $this->MaintainStatus(IS_INACTIVE);
            return;
        }

        $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
        if ($oauth_type == self::$CONNECTION_DEVELOPER) {
            $this->MaintainStatus(IS_ACTIVE);
        }
        if ($oauth_type == self::$CONNECTION_OAUTH) {
            if ($this->GetConnectUrl() == false) {
                $this->MaintainStatus(self::$IS_NOSYMCONCONNECT);
                return;
            }
            $refresh_token = $this->ReadAttributeString('ApiRefreshToken');
            if ($refresh_token == '') {
                $this->MaintainStatus(self::$IS_NOLOGIN);
            } else {
                $this->MaintainStatus(IS_ACTIVE);
            }
        }

        if (IPS_GetKernelRunlevel() == KR_READY) {
            if ($oauth_type == self::$CONNECTION_OAUTH) {
                $this->CommonRegisterOAuth($this->oauthIdentifer);
            }
            if ($oauth_type == self::$CONNECTION_DEVELOPER) {
                $hook = $this->ReadPropertyString('hook');
                if ($hook != '') {
                    $this->CommonRegisterHook($hook);
                }
                $register_webhook = $this->ReadPropertyBoolean('register_webhook');
                if ($register_webhook) {
                    $this->AddWebhook();
                } else {
                    $this->DropWebhook();
                }
            }
            $this->MaintainTimer('UpdateData', 1000);
        }
    }

    protected function ProcessHookData(): void
    {
        $this->SendDebug(__FUNCTION__, '_SERVER=' . $this->MaskDebug($_SERVER), 0);
        $this->SendDebug(__FUNCTION__, '_GET=' . $this->MaskDebug($_GET), 0);

        $module_disable = $this->ReadPropertyBoolean('module_disable');
        if ($module_disable) {
            http_response_code(404);
            die('Instance is disabled!');
        }

        $root = realpath(__DIR__);
        $uri = $_SERVER['REQUEST_URI'];
        if (substr($uri, -1) == '/') {
            http_response_code(404);
            die('File not found!');
        }
        $hook = $this->ReadPropertyString('hook');
        if ($hook == '') {
            http_response_code(404);
            die('File not found!');
        }
        $path = parse_url($uri, PHP_URL_PATH);
        $basename = substr($path, strlen($hook));
        if (substr($basename, 0, 1) == '/') {
            $basename = substr($basename, 1);
        }
        $this->SendDebug(__FUNCTION__, 'basename=' . $basename, 0);
        if ($basename == 'event') {
            $this->ProcessHook_Event();
            return;
        }
        if ($basename == 'oauth') {
            if ($this->CheckOAuthState((string) ($_GET['state'] ?? '')) == false) {
                http_response_code(400);
                echo $this->Translate('Login link is invalid, expired or has already been used - please reload the instance configuration and restart the login');
                return;
            }
            if ($this->OAuthStep2($_GET)) {
                $this->ClearOAuthState();
                // offene Instanz-Konfigurationen neu aufbauen, damit der Login-Button den neuen state enthält
                $this->ReloadForm();
                echo $this->Translate('Login was successful');
            } else {
                echo $this->Translate('Login was not successful');
            }
            return;
        }
        http_response_code(404);
        die('File not found!');
    }

    private function MaskDebug($data)
    {
        return $this->MaskSecrets($data, [], ['code']);
    }

    private function build_url($url, $params)
    {
        $n = 0;
        if (is_array($params)) {
            foreach ($params as $param => $value) {
                $url .= ($n++ ? '&' : '?') . $param . '=' . rawurlencode(strval($value));
            }
        }
        return $url;
    }

    private function build_header($headerfields)
    {
        $header = [];
        foreach ($headerfields as $key => $value) {
            $header[] = $key . ': ' . $value;
        }
        return $header;
    }

    public function Login()
    {
        $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
        if ($oauth_type == self::$CONNECTION_OAUTH) {
            $params = [
                'username' => IPS_GetLicensee(),
                'scope'    => implode(' ', self::$scopes),
            ];
            $url = $this->build_url('https://oauth.ipmagic.de/authorize/' . $this->oauthIdentifer, $params);
        }
        if ($oauth_type == self::$CONNECTION_DEVELOPER) {
            $params = [
                'client_id'    => $this->ReadPropertyString('Netatmo_Client'),
                'redirect_uri' => $this->GetOAuthRedirectUri(),
                'scope'        => implode(' ', self::$scopes),
                'state'        => $this->GetOAuthState(),
            ];
            $url = $this->build_url('https://' . self::$api_server . '/oauth2/authorize', $params);
        }
        $this->SendDebug(__FUNCTION__, 'url=' . $url, 0);
        return $url;
    }

    protected function Call4AccessToken($content)
    {
        $url = 'https://oauth.ipmagic.de/access_token/' . $this->oauthIdentifer;
        $this->SendDebug(__FUNCTION__, 'url=' . $url, 0);
        $this->SendDebug(__FUNCTION__, '    content=' . $this->MaskDebug($content), 0);

        $statuscode = 0;
        $err = '';
        $jdata = false;

        $time_start = microtime(true);
        $options = [
            'http' => [
                'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
                'method'  => 'POST',
                'content' => http_build_query($content)
            ]
        ];
        $context = stream_context_create($options);
        $cdata = @file_get_contents($url, false, $context);
        $duration = round(microtime(true) - $time_start, 2);
        $httpcode = 0;
        if ($cdata == false) {
            $this->LogMessage('file_get_contents() failed: url=' . $url, KL_WARNING);
            $this->SendDebug(__FUNCTION__, 'file_get_contents() failed: url=' . $url, 0);
        } else {
            if (IPS_GetKernelVersion() >= 8.5) {
                $http_response_header = http_get_last_response_headers();
            }
            if (isset($http_response_header[0]) && preg_match('/HTTP\/[0-9\.]+\s+([0-9]*)/', $http_response_header[0], $r)) {
                $httpcode = $r[1];
            } else {
                $this->SendDebug(__FUNCTION__, 'missing http_response_header', 0);
            }
        }
        $this->SendDebug(__FUNCTION__, ' => httpcode=' . $httpcode . ', duration=' . $duration . 's', 0);
        $this->SendDebug(__FUNCTION__, '    cdata=' . $this->MaskDebug($cdata), 0);

        if ($httpcode != 200) {
            if ($httpcode == 401) {
                $statuscode = self::$IS_UNAUTHORIZED;
                $err = 'got http-code ' . $httpcode . ' (unauthorized)';
            } elseif ($httpcode == 403) {
                $statuscode = self::$IS_FORBIDDEN;
                $err = 'got http-code ' . $httpcode . ' (forbidden)';
            } elseif ($httpcode == 409) {
                $data = $cdata;
            } elseif ($httpcode >= 500 && $httpcode <= 599) {
                $statuscode = self::$IS_SERVERERROR;
                $err = 'got http-code ' . $httpcode . ' (server error)';
            } else {
                $statuscode = self::$IS_HTTPERROR;
                $err = 'got http-code ' . $httpcode . ' (' . $this->HttpCode2Text($httpcode) . ')';
            }
        } elseif ($cdata == '') {
            $statuscode = self::$IS_NODATA;
            $err = 'no data';
        } else {
            $jdata = @json_decode((string) $cdata, true);
            if ($jdata == false) {
                $statuscode = self::$IS_INVALIDDATA;
                $err = 'malformed response';
            } else {
                if (isset($jdata['refresh_token']) == false) {
                    $statuscode = self::$IS_INVALIDDATA;
                    $err = 'malformed response';
                }
            }
        }
        if ($statuscode) {
            $this->SendDebug(__FUNCTION__, '    statuscode=' . $statuscode . ', err=' . $err, 0);
            $this->MaintainStatus($statuscode);
            return false;
        }
        return $jdata;
    }

    private function FetchRefreshToken($code)
    {
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('code=' . $code), 0);
        $jdata = $this->Call4AccessToken(['code' => $code]);
        if ($jdata == false) {
            $this->SendDebug(__FUNCTION__, 'got no token', 0);
            $this->SetBuffer('ApiAccessToken', '');
            return false;
        }
        $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskDebug($jdata), 0);
        $access_token = $jdata['access_token'] ?? '';
        $expiration = time() + ($jdata['expires_in'] ?? 0);
        $refresh_token = $jdata['refresh_token'];
        $this->FetchAccessToken($access_token, $expiration);
        return $refresh_token;
    }

    private function FetchAccessToken($access_token = '', $expiration = 0)
    {
        if ($access_token == '' && $expiration == 0) {
            $data = $this->GetBuffer('ApiAccessToken');
            if ($data != '') {
                $jtoken = @json_decode((string) $data, true);
                $access_token = $jtoken['access_token'] ?? '';
                $expiration = $jtoken['expiration'] ?? 0;
                $type = $jtoken['type'] ?? self::$CONNECTION_UNDEFINED;
                if ($type != self::$CONNECTION_OAUTH) {
                    if ($type != self::$CONNECTION_UNDEFINED) {
                        $this->WriteAttributeString('ApiRefreshToken', '');
                        $this->SendDebug(__FUNCTION__, 'connection-type changed', 0);
                    } else {
                        $this->SendDebug(__FUNCTION__, 'connection-type not set', 0);
                    }
                    $access_token = '';
                } elseif ($expiration < time()) {
                    $this->SendDebug(__FUNCTION__, 'access_token expired', 0);
                    $access_token = '';
                }
                if ($access_token != '') {
                    $this->SendDebug(__FUNCTION__, $this->MaskDebug('access_token=' . $access_token) . ', valid until ' . date('d.m.y H:i:s', $expiration), 0);
                    return $access_token;
                }
            } else {
                $this->SendDebug(__FUNCTION__, 'no saved access_token', 0);
            }
            $refresh_token = $this->ReadAttributeString('ApiRefreshToken');
            $this->SendDebug(__FUNCTION__, $this->MaskDebug('refresh_token=' . $refresh_token), 0);
            if ($refresh_token == '') {
                $this->SendDebug(__FUNCTION__, 'has no refresh_token', 0);
                $this->WriteAttributeString('ApiRefreshToken', '');
                $this->SetBuffer('ApiAccessToken', '');
                $this->MaintainTimer('UpdateData', 0);
                $this->MaintainStatus(self::$IS_NOLOGIN);
                return false;
            }
            $jdata = $this->Call4AccessToken(['refresh_token' => $refresh_token]);
            if ($jdata == false) {
                $this->SendDebug(__FUNCTION__, 'got no access_token', 0);
                $this->SetBuffer('ApiAccessToken', '');
                return false;
            }
            $access_token = $jdata['access_token'] ?? '';
            $expiration = time() + ($jdata['expires_in'] ?? 0);
            if (isset($jdata['refresh_token'])) {
                $refresh_token = $jdata['refresh_token'];
                $this->SendDebug(__FUNCTION__, $this->MaskDebug('new refresh_token=' . $refresh_token), 0);
                $this->WriteAttributeString('ApiRefreshToken', $refresh_token);
            }
        }
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('new access_token=' . $access_token) . ', valid until ' . date('d.m.y H:i:s', $expiration), 0);
        $jtoken = [
            'access_token' => $access_token,
            'expiration'   => $expiration,
            'type'         => self::$CONNECTION_OAUTH
        ];
        $this->SetBuffer('ApiAccessToken', json_encode($jtoken));
        return $access_token;
    }

    protected function ProcessOAuthData(): void
    {
        if (isset($_GET['code']) == false) {
            $this->SendDebug(__FUNCTION__, 'code missing, _GET=' . $this->MaskDebug($_GET), 0);
            $this->WriteAttributeString('ApiRefreshToken', '');
            $this->SetBuffer('ApiAccessToken', '');
            $this->MaintainTimer('UpdateData', 0);
            $this->MaintainStatus(self::$IS_NOLOGIN);
            return;
        }
        $refresh_token = $this->FetchRefreshToken($_GET['code']);
        if ($refresh_token === false) {
            $refresh_token = '';
        }
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('refresh_token=' . $refresh_token), 0);
        $this->WriteAttributeString('ApiRefreshToken', $refresh_token);
        if ($this->GetStatus() == self::$IS_NOLOGIN) {
            $this->MaintainTimer('UpdateData', 1000);
            $this->MaintainStatus(IS_ACTIVE);
        }
    }

    private function GetFormElements()
    {
        $formElements = $this->GetCommonFormElements('Netatmo Aircare I/O');

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            return $formElements;
        }

        $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
        if ($oauth_type == self::$CONNECTION_OAUTH || ($oauth_type == self::$CONNECTION_DEVELOPER && $this->GetConnectUrl() !== false)) {
            $formElements[] = [
                'type'    => 'Label',
                'caption' => $this->GetConnectStatusText(),
            ];
        }

        $formElements[] = [
            'type'    => 'CheckBox',
            'name'    => 'module_disable',
            'caption' => 'Disable instance'
        ];

        $formElements[] = [
            'type'    => 'Select',
            'name'    => 'OAuth_Type',
            'width'   => '400px',
            'caption' => 'Connection Type',
            'options' => [
                [
                    'caption' => 'Please select a connection type',
                    'value'   => self::$CONNECTION_UNDEFINED
                ],
                [
                    'caption' => 'via IP-Symcon Connect (not operational)',
                    'value'   => self::$CONNECTION_OAUTH
                ],
                [
                    'caption' => 'with Netatmo developer key',
                    'value'   => self::$CONNECTION_DEVELOPER
                ]
            ]
        ];

        if ($oauth_type == self::$CONNECTION_DEVELOPER) {
            $items = [];
            if (defined('GRANT_PASSWORD')) {
                $items[] = [
                    'type'    => 'Label',
                    'caption' => 'Netatmo-Account from https://my.netatmo.com'
                ];
                $items[] = [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'Netatmo_User',
                    'caption' => 'Username'
                ];
                $items[] = [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'Netatmo_Password',
                    'caption' => 'Password'
                ];
            }
            $items[] = [
                'type'    => 'Label',
                'caption' => 'Netatmo-Connect from https://dev.netatmo.com'
            ];
            $items[] = [
                'type'    => 'ValidationTextBox',
                'name'    => 'Netatmo_Client',
                'caption' => 'Client ID'
            ];
            $items[] = [
                'type'    => 'ValidationTextBox',
                'width'   => '400px',
                'name'    => 'Netatmo_Secret',
                'caption' => 'Client Secret'
            ];
            if (defined('GRANT_PASSWORD') == false) {
                if ($this->GetConnectUrl() == false) {
                    $items[] = [
                        'type'    => 'Label',
                        'caption' => 'Due to the API changes, password-based login with the developer key is no longer possible. Instead, the login must be triggered manually. Alternatively, the refresh token can be entered manually; see expert panel.',
                    ];
                    $items[] = [
                        'type'    => 'ValidationTextBox',
                        'width'   => '600px',
                        'caption' => 'Refresh token',
                        'value'   => $this->ReadAttributeString('ApiRefreshToken'),
                        'enabled' => false,
                    ];
                } else {
                    $captions = [
                        'Due to the API changes, password-based login with the developer key is no longer possible. Instead, the login must be triggered manually.',
                        '',
                        'Push "Login at Netatmo" in the action part of this configuration form.',
                        'At the webpage from Netatmo log in with your Netatmo username and password.',
                        'If the connection was successfull you get the message: "Login was successful". Close the browser window.',
                        'Return to this configuration form.',
                    ];
                    foreach ($captions as $caption) {
                        $items[] = [
                            'type'    => 'Label',
                            'caption' => $caption,
                        ];
                    }
                }
            }
            $formElements[] = [
                'type'    => 'ExpansionPanel',
                'items'   => $items,
                'caption' => 'Netatmo Access-Details'
            ];

            $items = [
                [
                    'type'    => 'Label',
                    'caption' => 'Webhook for receive data from Netatmo (must be reachable from internet)'
                ],
                [
                    'type'    => 'Label',
                    'bold'    => true,
                    'caption' => 'Note: still incomplete - received events are only output in the debug, not yet evaluated',
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'register_webhook',
                    'caption' => 'Register Webhook'
                ],
                [
                    'type'    => 'Label',
                    'caption' => $this->Translate('the base-URL will extended with') . ' "' . $this->ReadPropertyString('hook') . '/event"'
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'width'   => '400px',
                    'name'    => 'webhook_baseurl',
                    'caption' => 'Base-URL'
                ],
            ];
            if ($this->GetConnectUrl() != false) {
                $items[] = [
                    'type'    => 'Label',
                    'caption' => ' ... if not given, the Connect-URL is used'
                ];
            }
            $formElements[] = [
                'type'    => 'ExpansionPanel',
                'items'   => $items,
                'caption' => 'Webhook settings'
            ];
        }
        if ($oauth_type == self::$CONNECTION_OAUTH) {
            $items = [];
            $captions = [
                'Push "Login at Netatmo" in the action part of this configuration form.',
                'At the webpage from Netatmo log in with your Netatmo username and password.',
                'If the connection to IP-Symcon was successfull you get the message: "Netatmo successfully connected!". Close the browser window.',
                'Return to this configuration form.',
            ];
            foreach ($captions as $caption) {
                $items[] = [
                    'type'    => 'Label',
                    'caption' => $caption,
                ];
            }
            $formElements[] = [
                'type'    => 'ExpansionPanel',
                'items'   => $items,
                'caption' => 'Netatmo Login'
            ];
        }

        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => [
                [
                    'type'    => 'NumberSpinner',
                    'minimum' => 0,
                    'suffix'  => 'Minutes',
                    'name'    => 'UpdateDataInterval',
                    'caption' => 'Update interval'
                ],
            ],
            'caption' => 'Call settings'
        ];

        $formElements = array_merge($formElements, $this->GetLoggingDebugFormElements(true));

        return $formElements;
    }

    private function GetFormActions()
    {
        $formActions = [];

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            $formActions[] = $this->GetCompleteUpdateFormAction();

            $formActions[] = $this->GetInformationFormItem();
            $formActions[] = $this->GetReferencesFormAction();

            return $formActions;
        }

        $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
        if ($oauth_type != self::$CONNECTION_UNDEFINED) {
            $formActions[] = [
                'type'    => 'Button',
                'caption' => 'Login at Netatmo',
                'onClick' => 'echo "' . $this->Login() . '";',
            ];
        }

        $formActions[] = [
            'type'    => 'Button',
            'caption' => 'Update data',
            'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "UpdateData", "");',
        ];

        $items = [];

        $items[] = [
            'type'    => 'Button',
            'caption' => 'Clear token',
            'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "ClearToken", "");',
        ];

        $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
        if ($oauth_type == self::$CONNECTION_DEVELOPER) {
            $items[] = [
                'type'  => 'RowLayout',
                'items' => [
                    [
                        'type'    => 'Button',
                        'caption' => 'Register Webhook',
                        'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "AddWebhook", "");',
                    ],
                    [
                        'type'    => 'Button',
                        'caption' => 'Drop Webhook',
                        'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "DropWebhook", "");',
                    ],
                    [
                        'type'    => 'Button',
                        'caption' => 'Show registered webhooks',
                        'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "ListWebhooks", "");',
                    ],
                ],
            ];
            if ($this->GetConnectUrl() == false) {
                $items[] = [
                    'type'     => 'PopupButton',
                    'caption'  => 'Set refresh token',
                    'popup'    => [
                        'caption'  => 'Set refresh token',
                        'items'    => [
                            [
                                'type'    => 'Label',
                                'caption' => 'Generate the refresh token at https://dev.netatmo.com/apps/ for the app you are using. The scopes must be selected according to the default',
                            ],
                            [
                                'type'    => 'Label',
                                'caption' => $this->Translate('Needed scopes') . ': ' . implode(' ', self::$scopes),
                            ],
                            [
                                'type'    => 'ValidationTextBox',
                                'width'   => '600px',
                                'name'    => 'refresh_token',
                                'caption' => 'Refresh token'
                            ],
                        ],
                        'buttons' => [
                            [
                                'caption' => 'Set',
                                'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "SetRefreshToken", $refresh_token);',
                            ],
                        ],
                    ],
                ];
            }
        }

        $items[] = $this->GetInformationFormItem();

        $formActions[] = [
            'type'      => 'ExpansionPanel',
            'caption'   => 'Expert area',
            'expanded'  => false,
            'items'     => $items,
        ];

        $formActions[] = $this->GetReferencesFormAction();

        return $formActions;
    }

    private function LocalRequestAction($ident, $value)
    {
        $r = true;
        switch ($ident) {
            case 'UpdateData':
                $this->UpdateData();
                break;
            case 'ClearToken':
                $this->ClearToken();
                break;
            case 'SetRefreshToken':
                $this->SetRefreshToken($value);
                break;
            case 'AddWebhook':
                if ($this->ReadPropertyBoolean('register_webhook') == false) {
                    $this->PopupMessage($this->Translate('Registration of the webhook is not enabled (setting "Register Webhook" must be saved first)'));
                    break;
                }
                $this->AddWebhook();
                break;
            case 'DropWebhook':
                $this->DropWebhook();
                break;
            case 'ListWebhooks':
                $this->ListWebhooks();
                break;
            default:
                $r = false;
                break;
        }
        return $r;
    }

    public function RequestAction(string $ident, mixed $value): void
    {
        if ($this->LocalRequestAction($ident, $value)) {
            return;
        }
        if ($this->CommonRequestAction($ident, $value)) {
            return;
        }
        switch ($ident) {
            default:
                $this->SendDebug(__FUNCTION__, 'invalid ident ' . $ident, 0);
                break;
        }
    }

    private function SetUpdateInterval(): void
    {
        $min = $this->ReadPropertyInteger('UpdateDataInterval');
        $msec = $min > 0 ? $min * 1000 * 60 : 0;
        $this->MaintainTimer('UpdateData', $msec);
    }

    public function ForwardData(string $data): string
    {
        return $this->DataFlowEncodeResult($this->ProcessForwardData($data));
    }

    private function ProcessForwardData(string $data): string
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return '';
        }

        $jdata = $this->DataFlowDecode($data);
        if ($jdata == false) {
            $this->SendDebug(__FUNCTION__, 'invalid data => skip', 0);
            return '';
        }
        $this->SendDebug(__FUNCTION__, 'data=' . print_r($jdata, true), 0);

        $ret = '';
        if (isset($jdata['Function'])) {
            switch ($jdata['Function']) {
                case 'LastData':
                    $ret = $this->GetMultiBuffer('LastData');
                    break;
                default:
                    $this->SendDebug(__FUNCTION__, 'unknown function "' . $jdata['Function'] . '"', 0);
                    break;
            }
        } else {
            $this->SendDebug(__FUNCTION__, 'unknown message-structure', 0);
        }

        $this->SendDebug(__FUNCTION__, 'ret=' . print_r($ret, true), 0);
        return $ret;
    }

    private function GetOAuthRedirectUri()
    {
        return $this->GetConnectUrl() . $this->ReadPropertyString('hook') . '/oauth';
    }

    private function HasValidAccessToken(): bool
    {
        $jtoken = @json_decode((string) $this->GetBuffer('ApiAccessToken'), true);
        $access_token = $jtoken['access_token'] ?? '';
        $expiration = $jtoken['expiration'] ?? 0;
        return $access_token != '' && $expiration > time();
    }

    private function OAuthStep2($data): bool
    {
        if (isset($data['code']) == false) {
            $this->SendDebug(__FUNCTION__, 'item "code" ist missing in data=' . $this->MaskDebug($data), 0);
            if ($this->HasValidAccessToken()) {
                $this->SendDebug(__FUNCTION__, 'valid access_token exists, status unchanged', 0);
            } else {
                $this->MaintainStatus(self::$IS_INVALIDDATA);
                $this->SetMultiBuffer('LastData', '');
            }
            return false;
        }

        $url = 'https://' . self::$api_server . '/oauth2/token';

        $client_id = $this->ReadPropertyString('Netatmo_Client');
        $client_secret = $this->ReadPropertyString('Netatmo_Secret');

        $headerfields = [
            'Content-Type' => 'application/x-www-form-urlencoded;charset=UTF-8',
        ];
        $postfields = [
            'grant_type'    => 'authorization_code',
            'client_id'     => $client_id,
            'client_secret' => $client_secret,
            'code'          => $data['code'],
            'redirect_uri'  => $this->GetOAuthRedirectUri(),
            'scope'         => implode(' ', self::$scopes),
        ];

        $this->SendDebug(__FUNCTION__, 'postfields=' . $this->MaskDebug($postfields), 0);
        $header = $this->build_header($headerfields);
        $postdata = http_build_query($postfields);

        $data = '';
        $err = '';
        $statuscode = $this->do_HttpRequest($url, $header, $postdata, 'POST', $data, $err);
        if ($statuscode == 0) {
            $params = @json_decode((string) $data, true);
            $this->SendDebug(__FUNCTION__, 'params=' . $this->MaskDebug($params), 0);
            if (($params['access_token'] ?? '') == '') {
                $statuscode = self::$IS_INVALIDDATA;
                $err = "no 'access_token' in response";
            }
        }

        if ($statuscode) {
            $this->SendDebug(__FUNCTION__, $err, 0);
            if ($this->HasValidAccessToken()) {
                // z. B. doppelter Callback: der Code ist bereits eingelöst
                $this->SendDebug(__FUNCTION__, 'valid access_token exists, status unchanged', 0);
            } else {
                $this->LogMessage('url=' . $url . ', statuscode=' . $statuscode . ', err=' . $err, KL_WARNING);
                $this->MaintainStatus($statuscode);
                $this->SetMultiBuffer('LastData', '');
            }
            return false;
        }

        $access_token = $params['access_token'];
        $expires_in = $params['expires_in'] ?? 0;
        $expiration = time() + $expires_in - 60;
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('new access_token=' . $access_token) . ', valid until ' . date('d.m.y H:i:s', $expiration), 0);
        $jtoken = [
            'access_token' => $access_token,
            'expiration'   => $expiration,
            'type'         => self::$CONNECTION_DEVELOPER
        ];
        $this->SetBuffer('ApiAccessToken', json_encode($jtoken));

        if (isset($params['refresh_token'])) {
            $refresh_token = $params['refresh_token'];
            $this->SendDebug(__FUNCTION__, $this->MaskDebug('new refresh_token=' . $refresh_token), 0);
            $this->WriteAttributeString('ApiRefreshToken', $refresh_token);
        }

        $this->MaintainStatus(IS_ACTIVE);
        $this->MaintainTimer('UpdateData', 1000);
        $this->do_AddWebhook($access_token);

        return true;
    }

    // Timer und Aktionen (z.B. UpdateData und AddWebhook beim Start) laufen in eigenen Threads; ohne Sperre würden sie den
    // Token parallel erneuern und Netatmo verwirft den zuerst geholten Access-Token (http-code 403)
    private function GetApiAccessToken($with_webhook = true)
    {
        if (IPS_SemaphoreEnter($this->SemaphoreID, self::$semaphoreTM) == false) {
            $this->SendDebug(__FUNCTION__, 'unable to lock semaphore ' . $this->SemaphoreID, 0);
            return false;
        }
        try {
            $old_token = $this->GetBuffer('ApiAccessToken');
            $access_token = $this->do_GetApiAccessToken();
            $renewed = $access_token != false && $this->GetBuffer('ApiAccessToken') != $old_token;
        } finally {
            IPS_SemaphoreLeave($this->SemaphoreID);
        }
        // nach einer Erneuerung (u.a. nach dem Neustart) sicherstellen, dass der Webhook registriert ist
        if ($renewed && $with_webhook && $this->ReadPropertyInteger('OAuth_Type') == self::$CONNECTION_DEVELOPER) {
            $this->do_AddWebhook($access_token);
        }
        return $access_token;
    }

    private function do_GetApiAccessToken()
    {
        $oauth_type = $this->ReadPropertyInteger('OAuth_Type');
        switch ($oauth_type) {
            case self::$CONNECTION_OAUTH:
                $access_token = $this->FetchAccessToken();
                break;
            case self::$CONNECTION_DEVELOPER:
                $url = 'https://' . self::$api_server . '/oauth2/token';

                $client_id = $this->ReadPropertyString('Netatmo_Client');
                $client_secret = $this->ReadPropertyString('Netatmo_Secret');

                $jtoken = @json_decode((string) $this->GetBuffer('ApiAccessToken'), true);
                $access_token = $jtoken['access_token'] ?? '';
                $expiration = $jtoken['expiration'] ?? 0;
                $type = $jtoken['type'] ?? self::$CONNECTION_UNDEFINED;
                if ($type != self::$CONNECTION_DEVELOPER) {
                    if ($type != self::$CONNECTION_UNDEFINED) {
                        $this->WriteAttributeString('ApiRefreshToken', '');
                        $this->SendDebug(__FUNCTION__, 'connection-type changed', 0);
                    } else {
                        $this->SendDebug(__FUNCTION__, 'connection-type not set', 0);
                    }
                    $access_token = '';
                } elseif ($expiration < time()) {
                    $this->SendDebug(__FUNCTION__, 'access_token expired', 0);
                    $access_token = '';
                }
                if ($access_token != '') {
                    $this->SendDebug(__FUNCTION__, 'old access_token, valid until ' . date('d.m.y H:i:s', $expiration), 0);
                } else {
                    $refresh_token = $this->ReadAttributeString('ApiRefreshToken');
                    if ($refresh_token == '') {
                        if (defined('GRANT_PASSWORD')) {
                            $user = $this->ReadPropertyString('Netatmo_User');
                            $password = $this->ReadPropertyString('Netatmo_Password');
                            $postdata = [
                                'grant_type'    => 'password',
                                'client_id'     => $client_id,
                                'client_secret' => $client_secret,
                                'username'      => $user,
                                'password'      => $password,
                                'scope'         => implode(' ', self::$scopes),
                            ];
                        } else {
                            $this->SendDebug(__FUNCTION__, 'grant_type "password" is not longer supported, set "refresh_token" manually', 0);
                            $this->MaintainStatus(self::$IS_NOLOGIN);
                            return false;
                        }
                    } else {
                        $postdata = [
                            'grant_type'    => 'refresh_token',
                            'client_id'     => $client_id,
                            'client_secret' => $client_secret,
                            'refresh_token' => $refresh_token
                        ];
                    }

                    $data = '';
                    $err = '';
                    $statuscode = $this->do_HttpRequest($url, '', $postdata, 'POST', $data, $err);
                    if ($statuscode == 0) {
                        $params = @json_decode((string) $data, true);
                        $this->SendDebug(__FUNCTION__, 'params=' . $this->MaskDebug($params), 0);
                        if (($params['access_token'] ?? '') == '') {
                            $statuscode = self::$IS_INVALIDDATA;
                            $err = "no 'access_token' in response";
                        }
                    }

                    if ($statuscode) {
                        $this->LogMessage('url=' . $url . ', statuscode=' . $statuscode . ', err=' . $err, KL_WARNING);
                        $this->SendDebug(__FUNCTION__, $err, 0);
                        $this->MaintainStatus($statuscode);
                        $this->SetMultiBuffer('LastData', '');
                        return false;
                    }

                    $access_token = $params['access_token'];
                    $expires_in = $params['expires_in'] ?? 0;
                    $expiration = time() + $expires_in - 60;
                    $this->SendDebug(__FUNCTION__, $this->MaskDebug('new access_token=' . $access_token) . ', valid until ' . date('d.m.y H:i:s', $expiration), 0);
                    $jtoken = [
                        'access_token' => $access_token,
                        'expiration'   => $expiration,
                        'type'         => self::$CONNECTION_DEVELOPER
                    ];
                    $this->SetBuffer('ApiAccessToken', json_encode($jtoken));

                    if (isset($params['refresh_token'])) {
                        $refresh_token = $params['refresh_token'];
                        $this->SendDebug(__FUNCTION__, $this->MaskDebug('new refresh_token=' . $refresh_token), 0);
                        $this->WriteAttributeString('ApiRefreshToken', $refresh_token);
                    }

                    $this->MaintainStatus(IS_ACTIVE);
                }
                break;
            default:
                $access_token = false;
                break;
        }
        return $access_token;
    }

    private function UpdateData(): void
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            if ($this->GetStatus() == self::$IS_NOLOGIN) {
                $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => pause', 0);
                $this->MaintainTimer('UpdateData', 0);
            } else {
                $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            }
            return;
        }

        $this->SendDebug(__FUNCTION__, '', 0);
        $access_token = $this->GetApiAccessToken();
        if ($access_token == false) {
            if ($this->GetStatus() == self::$IS_NOLOGIN) {
                $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => pause', 0);
                $this->MaintainTimer('UpdateData', 0);
            } else {
                $this->SetUpdateInterval();
            }
            return;
        }

        $header = [
            'Accept: application/json',
            'Authorization: Bearer ' . $access_token,
        ];
        $url = 'https://' . self::$api_server . '/api/gethomecoachsdata';

        $data = '';
        $err = '';
        $statuscode = $this->do_HttpRequest($url, $header, '', 'GET', $data, $err);
        if ($statuscode == 0) {
            $jdata = @json_decode((string) $data, true);
            $this->SendDebug(__FUNCTION__, 'jdata=' . print_r($jdata, true), 0);
            $status = $jdata['status'] ?? '';
            if ($status != 'ok') {
                $err = 'got status "' . $status . '"';
                $statuscode = self::$IS_INVALIDDATA;
            } else {
                $empty = true;
                if (isset($jdata['body']['devices'])) {
                    $devices = $jdata['body']['devices'];
                    $this->SendDebug(__FUNCTION__, 'devices=' . print_r($devices, true), 0);
                    if (count($devices)) {
                        $empty = false;
                    }
                }
                if ($empty) {
                    $err = 'data contains no sensor';
                    $statuscode = self::$IS_NOPRODUCT;
                    $this->MaintainTimer('UpdateData', 0);
                }
            }
        } elseif ($statuscode == self::$IS_FORBIDDEN) {
            $this->SetBuffer('ApiAccessToken', '');
        }

        if ($statuscode) {
            $this->LogMessage('url=' . $url . ', statuscode=' . $statuscode . ', err=' . $err, KL_WARNING);
            $this->SendDebug(__FUNCTION__, $err, 0);
            $this->MaintainStatus($statuscode);
            $this->SetMultiBuffer('LastData', '');
            return;
        }

        $this->SendDebug(__FUNCTION__, 'data=' . print_r($data, true), 0);
        $sdata = [
            'DataID' => '{53264646-2842-AA77-59F7-3722D44C2100}',
            'Buffer' => $data,
        ];
        $this->SendDebug(__FUNCTION__, 'SendDataToChildren(' . print_r($sdata, true) . ')', 0);
        $this->CommonSendDataToChildren($sdata);

        $this->SetMultiBuffer('LastData', $data);

        $this->MaintainStatus(IS_ACTIVE);

        $this->SetUpdateInterval();
    }

    private function ClearToken(): void
    {
        $refresh_token = $this->ReadAttributeString('ApiRefreshToken');
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('clear refresh_token=' . $refresh_token), 0);
        $this->WriteAttributeString('ApiRefreshToken', '');

        $access_token = $this->GetApiAccessToken(false);
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('clear access_token=' . $access_token), 0);
        $this->SetBuffer('ApiAccessToken', '');
    }

    private function SetRefreshToken($refresh_token): void
    {
        $this->SendDebug(__FUNCTION__, $this->MaskDebug('set refresh_token=' . $refresh_token), 0);
        $this->WriteAttributeString('ApiRefreshToken', $refresh_token);
        $jtoken = [
            'access_token' => '',
            'expiration'   => 0,
            'type'         => self::$CONNECTION_DEVELOPER
        ];
        $this->SetBuffer('ApiAccessToken', json_encode($jtoken));
        $this->GetApiAccessToken();
        $this->ReloadForm();
    }

    private function GetWebhookBaseUrl()
    {
        $webhook_baseurl = $this->ReadPropertyString('webhook_baseurl');
        if ($webhook_baseurl == '') {
            $webhook_baseurl = (string) $this->GetConnectUrl();
        }
        return $webhook_baseurl;
    }

    private function GetWebhookUrl()
    {
        $webhook_baseurl = $this->GetWebhookBaseUrl();
        $hook = $this->ReadPropertyString('hook');
        if ($webhook_baseurl == '' || $hook == '') {
            return '';
        }
        return $webhook_baseurl . $hook . '/event';
    }

    private function ProcessHook_Event(): void
    {
        $data = (string) file_get_contents('php://input');
        $this->SendDebug(__FUNCTION__, 'method=' . ($_SERVER['REQUEST_METHOD'] ?? '') . ', data="' . $data . '"', 0);

        $x_netatmo_secret = $_SERVER['HTTP_X_NETATMO_SECRET'] ?? '';
        if ($data == '' || $x_netatmo_secret == '') {
            $this->SendDebug(__FUNCTION__, 'missing data or signature', 0);
            http_response_code(400);
            die('missing data');
        }

        // HMAC-SHA256 über die Rohdaten mit dem Client-Secret der App
        $client_secret = $this->ReadPropertyString('Netatmo_Secret');
        $hash = hash_hmac('sha256', $data, $client_secret);
        if (hash_equals($hash, $x_netatmo_secret) == false) {
            $this->SendDebug(__FUNCTION__, 'signature mismatch', 0);
            $this->LogMessage('webhook: signature mismatch', KL_WARNING);
            http_response_code(401);
            die('bad data');
        }
        $this->SendDebug(__FUNCTION__, 'signature ok', 0);

        $jdata = @json_decode($data, true);
        if ($jdata == false) {
            $this->SendDebug(__FUNCTION__, 'malformed data', 0);
            http_response_code(406);
            die('malformed data');
        }
        $this->SendDebug(__FUNCTION__, 'jdata=' . print_r($jdata, true), 0);

        $this->SetBuffer('LastWebhookData', json_encode(['tstamp' => time(), 'data' => $jdata]));

        http_response_code(200);

        $push_type = $jdata['push_type'] ?? '';
        switch ($push_type) {
            case 'webhook_activation':
                // Bestätigung der Registrierung, enthält keine Daten
                $this->SendDebug(__FUNCTION__, 'push_type=' . $push_type . ' (registration confirmed)', 0);
                break;
            case 'webhook_deletion':
                // Bestätigung der Löschung; kommt ggf. verzögert bzw. mehrfach, deshalb keine Auswertung
                $this->SendDebug(__FUNCTION__, 'push_type=' . $push_type . ' (deletion confirmed)', 0);
                break;
            default:
                // Aufbau der Meldungen zu Aircare noch unbekannt, deshalb (noch) keine Auswertung
                $this->SendDebug(__FUNCTION__, 'push_type=' . $push_type . ' => not evaluated yet', 0);
                break;
        }
    }

    private function AddWebhook(): void
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return;
        }

        $register_webhook = $this->ReadPropertyBoolean('register_webhook');
        if ($register_webhook == false) {
            $this->SendDebug(__FUNCTION__, 'don\'t register webhook', 0);
            return;
        }

        $access_token = $this->GetApiAccessToken(false);
        if ($access_token == false) {
            return;
        }

        $this->do_AddWebhook($access_token);
    }

    private function do_WebhookRequest($access_token, $mode, $postdata, &$jdata): bool
    {
        $header = [
            'Accept: application/json',
            'Authorization: Bearer ' . $access_token,
        ];
        if ($mode == 'POST') {
            $header[] = 'Content-Type: application/json';
        }

        $url = 'https://' . self::$api_server . '/webhooks/v1';

        $jdata = false;
        $data = '';
        $err = '';
        $statuscode = $this->do_HttpRequest($url, $header, $postdata, $mode, $data, $err);
        if ($statuscode == 0) {
            $jdata = @json_decode((string) $data, true);
            $this->SendDebug(__FUNCTION__, 'mode=' . $mode . ', jdata=' . print_r($jdata, true), 0);
            $status = is_array($jdata) ? ($jdata['status'] ?? '') : '';
            if ($status != 'ok') {
                $err = 'got status "' . $status . '"';
                $statuscode = self::$IS_INVALIDDATA;
            }
        }
        if ($statuscode) {
            $this->LogMessage('url=' . $url . ', mode=' . $mode . ', statuscode=' . $statuscode . ', err=' . $err, KL_WARNING);
            $this->SendDebug(__FUNCTION__, 'mode=' . $mode . ', ' . $err, 0);
            $this->MaintainStatus($statuscode);
            return false;
        }

        $this->MaintainStatus(IS_ACTIVE);
        return true;
    }

    private function do_AddWebhook($access_token): void
    {
        $register_webhook = $this->ReadPropertyBoolean('register_webhook');
        if ($register_webhook == false) {
            $this->SetBuffer('WebhookRegistered', '');
            return;
        }

        $webhook_url = $this->GetWebhookUrl();
        if ($webhook_url == '') {
            $this->SendDebug(__FUNCTION__, 'webhook-url missing', 0);
            $this->SetBuffer('WebhookRegistered', '');
            return;
        }
        $this->SendDebug(__FUNCTION__, 'webhook_url=' . $webhook_url, 0);

        $this->SetBuffer('WebhookRegistered', '');

        $jdata = false;
        if ($this->do_WebhookRequest($access_token, 'GET', '', $jdata) == false) {
            return;
        }

        $add = true;
        $del = false;
        foreach ((array) ($jdata['body'] ?? []) as $e) {
            if (is_array($e) && ($e['url'] ?? '') == $webhook_url) {
                $add = false;
            } else {
                $del = true;
            }
        }
        $this->SendDebug(__FUNCTION__, 'add=' . $this->bool2str($add) . ', del=' . $this->bool2str($del), 0);

        if ($del) {
            if ($this->do_WebhookRequest($access_token, 'DELETE', '', $jdata) == false) {
                return;
            }
            // DELETE entfernt alle Webhooks (der App), also auch die eigene URL => neu anlegen
            $add = true;
        }

        if ($add) {
            $postdata = json_encode(['url' => $webhook_url]);
            if ($this->do_WebhookRequest($access_token, 'POST', $postdata, $jdata) == false) {
                return;
            }
            $this->LogMessage('webhook registered: ' . $webhook_url, KL_NOTIFY);
        }

        $this->SetBuffer('WebhookRegistered', $webhook_url);
    }

    private function DropWebhook(): void
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return;
        }

        $access_token = $this->GetApiAccessToken(false);
        if ($access_token == false) {
            return;
        }

        $jdata = false;
        if ($this->do_WebhookRequest($access_token, 'DELETE', '', $jdata)) {
            $this->SetBuffer('WebhookRegistered', '');
        }
    }

    private function ListWebhooks(): void
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            $this->PopupMessage($this->GetStatusText());
            return;
        }

        $access_token = $this->GetApiAccessToken(false);
        if ($access_token == false) {
            $this->PopupMessage($this->Translate('no access token'));
            return;
        }

        $jdata = false;
        if ($this->do_WebhookRequest($access_token, 'GET', '', $jdata) == false) {
            $this->PopupMessage($this->Translate('query failed'));
            return;
        }

        $urls = [];
        foreach ((array) ($jdata['body'] ?? []) as $e) {
            $urls[] = is_array($e) ? ($e['url'] ?? json_encode($e)) : (string) $e;
        }
        $msg = $this->Translate('registered webhooks') . ': ' . (count($urls) ? implode(', ', $urls) : '-');

        $s = $this->GetBuffer('LastWebhookData');
        $j = @json_decode((string) $s, true);
        if ($j != false) {
            $msg .= PHP_EOL . PHP_EOL . $this->Translate('last received data') . ' (' . date('d.m.Y H:i:s', (int) ($j['tstamp'] ?? 0)) . '):' . PHP_EOL . json_encode($j['data'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        $this->PopupMessage($msg);
    }

    private function do_HttpRequest($url, $header, $postdata, $mode, &$data, &$err)
    {
        $this->SendDebug(__FUNCTION__, 'http-' . $mode . ': url=' . $url, 0);
        $time_start = microtime(true);

        if ($header != '') {
            $this->SendDebug(__FUNCTION__, '    header=' . $this->MaskDebug($header), 0);
        }
        if ($postdata != '') {
            $this->SendDebug(__FUNCTION__, '    postdata=' . $this->MaskDebug($postdata), 0);
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        if ($header) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
        }
        switch ($mode) {
            case 'GET':
                break;
            case 'POST':
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $postdata);
                break;
            case 'PUT':
                curl_setopt($ch, CURLOPT_POSTFIELDS, $postdata);
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $mode);
                break;
            case 'DELETE':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $mode);
                break;
        }

        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($ch, CURLOPT_HEADER, 0);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        $cdata = curl_exec($ch);
        $cerrno = curl_errno($ch);
        $cerror = $cerrno ? curl_error($ch) : '';
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (IPS_GetKernelVersion() < 8.5) {
            curl_close($ch);
        }

        $duration = round(microtime(true) - $time_start, 2);
        $this->SendDebug(__FUNCTION__, ' => errno=' . $cerrno . ', httpcode=' . $httpcode . ', duration=' . $duration . 's', 0);
        $this->SendDebug(__FUNCTION__, '    cdata=' . $this->MaskDebug($cdata), 0);

        $statuscode = 0;
        $err = '';
        $data = '';

        if ($cerrno) {
            $statuscode = self::$IS_SERVERERROR;
            $err = 'got curl-errno ' . $cerrno . ' (' . $cerror . ')';
        } elseif ($httpcode != 200) {
            if ($httpcode == 401) {
                $statuscode = self::$IS_UNAUTHORIZED;
                $err = 'got http-code ' . $httpcode . ' (unauthorized)';
            } elseif ($httpcode == 403) {
                $statuscode = self::$IS_FORBIDDEN;
                $err = 'got http-code ' . $httpcode . ' (forbidden)';
            } elseif ($httpcode == 406) {
                $statuscode = self::$IS_HTTPERROR;
                $err = 'got http-code ' . $httpcode . ' (not acceptable)';
            } elseif ($httpcode == 409) {
                $data = $cdata;
            } elseif ($httpcode >= 500 && $httpcode <= 599) {
                $statuscode = self::$IS_SERVERERROR;
                $err = 'got http-code ' . $httpcode . ' (server error)';
            } else {
                $statuscode = self::$IS_HTTPERROR;
                $err = 'got http-code ' . $httpcode . ' (' . $this->HttpCode2Text($httpcode) . ')';
            }
        } elseif ($cdata == '') {
            $statuscode = self::$IS_NODATA;
            $err = 'no data';
        } else {
            $jdata = @json_decode((string) $cdata, true);
            if ($jdata == false) {
                $statuscode = self::$IS_INVALIDDATA;
                $err = 'malformed response';
            } else {
                $data = $cdata;
            }
        }

        $this->SendDebug(__FUNCTION__, '    statuscode=' . $statuscode . ', err=' . $err, 0);
        $this->SendDebug(__FUNCTION__, '    data=' . $this->MaskDebug($data), 0);

        $collectApiCallStats = $this->ReadPropertyBoolean('collectApiCallStats');
        if ($collectApiCallStats) {
            $this->ApiCallCollect($url, $err, $statuscode);
        }

        return $statuscode;
    }
}
