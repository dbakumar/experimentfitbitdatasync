<?php
// Set the namespace defined in your config file
namespace HealthPartners\Institute\FitbitDataSync;

// For Guzzle HTTP Client - Use REDcap provided
require_once __DIR__ . '/vendor/autoload.php';

use REDCap;
use DCarbone\PHPFHIR\R4\FHIRResource\FHIRObservation;
use DCarbone\PHPFHIR\R4\FHIRElement\FHIRIdentifier;
use DCarbone\PHPFHIR\R4\FHIRElement\FHIRCodeableConcept;
use DCarbone\PHPFHIR\R4\FHIRElement\FHIRCoding;
use DCarbone\PHPFHIR\R4\FHIRElement\FHIRPeriod;
use DCarbone\PHPFHIR\R4\FHIRElement\FHIRQuantity;
use DCarbone\PHPFHIR\R4\FHIRElement\FHIRString;
use DCarbone\PHPFHIR\R4\FHIRElement\FHIRDecimal;
use DCarbone\PHPFHIR\R4\FHIRElement\FHIRDateTime;

class FitbitDataSync extends \ExternalModules\AbstractExternalModule
{
    private $fitbitClientId;
    private $fitbitClientSecret;
    private $fitbitAuthURL;
    private $fitbitTokenURL;
    private $fitbitAccessTokenField;
    private $fitbitRefreshTokenField;
    private $fitbitScope;
    private $fitbitRedirectURL;
    private $fitbitInviteURL;
    private $fitbitProjectSalt;
    private $fitbitRecordEncryptKey;
    private $fitbitSleepLogStoreField;
    private $fitbitSleepLogRepeatingForm;
    private $fitbitSleepLogDateField;

    public function __construct()
    {
        parent::__construct();
    }

    public function generateInviteURL()
    {
        $record_id_field = REDCap::getRecordIdField();
        $this->fitbitInviteURLField = $this->getProjectSetting("participant-auth-url-field");
        $this->fitbitAuthURL = $this->getProjectSetting("fitbit-auth-url");
        $this->fitbitClientId = $this->getProjectSetting("fitbit-client-id");
        $this->fitbitScope = $this->getProjectSetting("fitbit-scope");
        $this->fitbitRedirectURL =  $this->getProjectSetting("fitbit-redirect-url");
        $this->fitbitProjectSalt =  $this->getProjectSetting("fitbit-salt");
        $this->fitbitRecordEncryptKey = $this->getProjectSetting("participant-encrypt-key-field");
        $this->fitbitRefreshTokenField = $this->getProjectSetting("refresh-token-field");

        $filterLogic = "([" . $this->fitbitInviteURLField . "]" . " = ''" . ")  ";
        //echo "### : ". $filterLogic;
        if (isset($this->fitbitInviteURLField)) {
            $readParams = array('project_id' => $this->getProjectId(), 'fields' => array($record_id_field, $this->fitbitInviteURL), 'filterLogic' => $filterLogic);
            $data = REDCap::getData($readParams);
            //print_r($data);
            foreach ($data as $recordid => $event) {
                foreach ($event as $eventid => $curr_record) {
                    $url = "";
                    $uniqueOAuthState = "";
                    $uniqueOAuthState = $this->getProjectId().md5($this->fitbitProjectSalt . NOW . $curr_record[$record_id_field]).$curr_record[$record_id_field];
                    $url = $this->fitbitAuthURL . "?response_type=code&client_id=$this->fitbitClientId&scope=" . rawurlencode($this->fitbitScope) . "&redirect_uri=" . rawurlencode($this->fitbitRedirectURL) . "&state=" . $uniqueOAuthState;
                    if (!empty($url) && !empty($uniqueOAuthState)) {
                        $writeDataArray = array();
                        $writeDataArray[$curr_record[$record_id_field]][$eventid][$record_id_field] = $curr_record[$record_id_field];
                        $writeDataArray[$curr_record[$record_id_field]][$eventid][$this->fitbitRecordEncryptKey] = $uniqueOAuthState;
                        $writeDataArray[$curr_record[$record_id_field]][$eventid][$this->fitbitInviteURLField] = $url;
                        //print_r($writeDataArray);
                        $saveREDCapResponse = REDCap::saveData($this->getProjectId(), 'array', $writeDataArray, 'overwrite');
                        //print_r($saveREDCapResponse);
                    }
                }
            }
        }
        return TRUE;
    }

    /**
     * Used to get access token from Fitbit service through token url
     */

    public function getAccessToken($code, $state)
    {
        $record_id_field = REDCap::getRecordIdField();
        $this->fitbitClientId = $this->getProjectSetting("fitbit-client-id");
        $this->fitbitClientSecret = $this->getProjectSetting("fitbit-client-secret");
        $this->fitbitTokenURL = $this->getProjectSetting("fitbit-token-url");
        $this->fitbitRedirectURL =  $this->getProjectSetting("fitbit-redirect-url");
        $this->fitbitRecordEncryptKey = $this->getProjectSetting("participant-encrypt-key-field");
        $this->fitbitAccessTokenField = $this->getProjectSetting("access-token-field");
        $this->fitbitRefreshTokenField = $this->getProjectSetting("refresh-token-field");
        $basicToken = "";
        $basicToken = base64_encode($this->fitbitClientId . ":" . $this->fitbitClientSecret);

        if (isset($this->fitbitTokenURL) && !empty($basicToken) && !empty($code) && !empty($state)) {
            try {
                $client = new \GuzzleHttp\Client();
                $response = $client->request('POST', $this->fitbitTokenURL, [
                    'form_params' => [
                        'code' => $code,
                        'grant_type' => 'authorization_code',
                        'client_id' => $this->fitbitClientId,
                        'state' => $state,
                        'redirect_uri' => $this->fitbitRedirectURL
                    ],
                    'headers' => [
                        'cache-control' => 'no-cache',
                        'content-type' => 'application/x-www-form-urlencoded',
                        'Authorization' => 'Basic ' . $basicToken
                    ]
                ]);


                if ($response->getStatusCode() == 200) {

                    $result = json_decode($response->getBody()->getContents(), true);

                    if (isset($this->fitbitRecordEncryptKey) && isset($result['access_token']) && isset($result['refresh_token'])) {

                        $filterLogic = "[" . $this->fitbitRecordEncryptKey . "]" . " =  '$state'";

                        $readParams = array('project_id' => $this->getProjectId(), 'return_format' => 'array', 'fields' => array($record_id_field, $this->fitbitRecordEncryptKey), 'filterLogic' => $filterLogic);
                        //$recordIddataJSON = REDCap::getData($this->getProjectId(), 'json', NULL, NULL, NULL, FALSE, FALSE, FALSE);
                        //print_r($recordIddataJSON);
                        //$data = json_decode($recordIddataJSON, TRUE);
                        $data = REDCap::getData($readParams);
                        //print_r($data);
                        if (count($data) == 1) {
                            foreach ($data as $recordid => $event) {
                                foreach ($event as $eventid => $curr_record) {
                                    $writeDataArray = array();
                                    $writeDataArray[$curr_record[$record_id_field]][$eventid][$record_id_field] = $curr_record[$record_id_field];
                                    $writeDataArray[$curr_record[$record_id_field]][$eventid][$this->fitbitAccessTokenField] = $result['access_token'];
                                    $writeDataArray[$curr_record[$record_id_field]][$eventid][$this->fitbitRefreshTokenField] = $result['refresh_token'];
                                    $saveREDCapResponse = REDCap::saveData($this->getProjectId(), 'array', $writeDataArray, 'overwrite');
                                    //print_r($saveREDCapResponse);
                                }
                            }
                        }
                    }
                }
            } catch (\Exception $e) {
                echo 'Message: ' . $e->getMessage();
            }
            return TRUE;
        } else {
            return FALSE;
        }
    }



    /**
     * Used to get sleep log data from Fitbit server and store to configured repleating form
     * This function is intended to be called by a recurring cron job.
     */
    public function getLastNightSleepLog()
    {
        // STEP 1: Load all the required settings from the REDCap Project's External Module configuration.
        // These settings map the module to specific fields in the project (e.g., where to store tokens, which form to use for sleep logs).
        $record_id_field = REDCap::getRecordIdField();
        $this->fitbitClientId = $this->getProjectSetting("fitbit-client-id");
        $this->fitbitClientSecret = $this->getProjectSetting("fitbit-client-secret");
        $this->fitbitTokenURL = $this->getProjectSetting("fitbit-token-url");
        $this->fitbitRedirectURL =  $this->getProjectSetting("fitbit-redirect-url");
        $this->fitbitAccessTokenField = $this->getProjectSetting("access-token-field");
        $this->fitbitRefreshTokenField = $this->getProjectSetting("refresh-token-field");
        $this->fitbitSleepLogStoreField = $this->getProjectSetting("sleeplog-store-field");
        $this->fitbitSleepLogRepeatingForm = $this->getProjectSetting("sleeplogrepeating-form");
        $this->fitbitSleepLogDateField = $this->getProjectSetting("sleeplog-date-field");

        // Failsafe: Ensure that all required fields for this operation have been configured in the project.
        if (
            isset($this->fitbitSleepLogStoreField) && !empty($this->fitbitSleepLogStoreField)
            && isset($this->fitbitSleepLogRepeatingForm) &&  !empty($this->fitbitSleepLogRepeatingForm)
            && isset($this->fitbitSleepLogDateField) && !empty($this->fitbitSleepLogDateField)
        ) {
            // Everything is set, so continue further.
        } else {
            // If the required fields aren't set, exit the function.
            return FALSE;
        }

        // Prepare the Authorization token for the Fitbit API. It's a Base64 encoded string of "client_id:client_secret".
        $basicToken = "";
        $basicToken = base64_encode($this->fitbitClientId . ":" . $this->fitbitClientSecret);

        // STEP 2: Find all participants in the project who have authorized the Fitbit connection.
        // We do this by getting all records where the 'refresh token' field is not empty.
        $filterLogic = "[" . $this->fitbitRefreshTokenField . "]" . " !=  ''";

        // Use REDCap::getData to fetch the record ID and refresh token for all matching records.
        $readParams = array('project_id' => $this->getProjectId(), 'return_format' => 'array', 'fields' => array($record_id_field, $this->fitbitRefreshTokenField), 'filterLogic' => $filterLogic);
        $data = REDCap::getData($readParams);

        // Proceed only if we found at least one authorized participant.
        if (count($data) > 0) {
            // Loop through each authorized participant record.
            foreach ($data as $recordid => $event) {
                foreach ($event as $eventid => $curr_record) {
                    try {
                        // STEP 3: For each participant, use their Refresh Token to get a new Access Token.
                        // Access Tokens are short-lived, so we get a new one for each batch run.
                        $client = new \GuzzleHttp\Client();
                        $result = [];
                        $response = $client->request('POST', $this->fitbitTokenURL, [
                            'form_params' => [
                                'refresh_token' => $curr_record[$this->fitbitRefreshTokenField],
                                'grant_type' => 'refresh_token'
                            ],
                            'headers' => [
                                'cache-control' => 'no-cache',
                                'content-type' => 'application/x-www-form-urlencoded',
                                'Authorization' => 'Basic ' . $basicToken
                            ]
                        ]);

                        // If we successfully get a new token, save both the new Access Token and the new Refresh Token back to the participant's record.
                        if ($response->getStatusCode() == 200) {
                            $result = json_decode($response->getBody()->getContents(), true);
                            $writeDataArray = array();
                            $writeDataArray[$curr_record[$record_id_field]][$eventid][$record_id_field] = $curr_record[$record_id_field];
                            $writeDataArray[$curr_record[$record_id_field]][$eventid][$this->fitbitAccessTokenField] = $result['access_token'];
                            $writeDataArray[$curr_record[$record_id_field]][$eventid][$this->fitbitRefreshTokenField] = $result['refresh_token'];
                            $saveREDCapResponse = REDCap::saveData($this->getProjectId(), 'array', $writeDataArray, 'overwrite');
                        }

                        // STEP 4: Fetch the actual device data from the Fitbit API.
                        // We use the new Access Token we just received for authorization.
                        $yesterdayParamFormat = date('Y-m-d', strtotime("-1 days"));
                        $url = "https://api.fitbit.com/1.2/user/-/sleep/date/" . $yesterdayParamFormat . ".JSON";

                        $sleepLogResponse = $client->request('GET', $url, [
                            'headers' => [
                                'cache-control' => 'no-cache',
                                'accept' => 'application/json',
                                'Authorization' => 'Bearer ' . $result['access_token']
                            ]
                        ]);

                        // STEP 5: Store the retrieved data into REDCap.
                        if ($sleepLogResponse->getStatusCode() == 200 && isset($yesterdayParamFormat)) {
                            // Get the raw JSON response body from Fitbit. This is the complete, raw data.
                            $responseContent =  $sleepLogResponse->getBody()->getContents();

                            $storeFormat = $this->getProjectSetting('store-format');
                            if ($storeFormat === 'fhir') {
                                $responseContent = $this->convertToFhirSleepObservation($responseContent, $curr_record[$record_id_field]);
                            }

                            // **THIS IS THE CORE LOGIC FOR STORING DATA IN "DIFFERENT DATA ITEMS"**
                            // 1. Find the last repeating instance number for this participant for the sleep log form.
                            $lastInstanceId = $this->getLastRepeatingFormInstance($curr_record[$record_id_field], $this->fitbitSleepLogRepeatingForm);

                            // 2. Create a data payload for REDCap. This specifies that we are adding data to a new instance of a repeating instrument.
                            $redcapWriteJSONArray =  [
                                [
                                    "record_id"  => $curr_record[$record_id_field],
                                    // Specify which repeating form to add to.
                                    "redcap_repeat_instrument" => $this->fitbitSleepLogRepeatingForm,
                                    // Specify the new instance number (the next available one).
                                    "redcap_repeat_instance" => $lastInstanceId + 1,
                                    // Store the raw JSON from Fitbit into the configured 'store' field.
                                    // NOTE: No conversion to FHIR happens here. This is raw device data.
                                    $this->fitbitSleepLogStoreField => $responseContent,
                                    // Store the date of the log into the configured 'date' field.
                                    $this->fitbitSleepLogDateField => $yesterdayParamFormat
                                ]
                            ];

                            // 3. Save the new repeating instance data to REDCap.
                            $redcapWriteJSON = json_encode($redcapWriteJSONArray, JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE);
                            $redcapWriteJSONResponse = REDCap::saveData($this->getProjectId(), 'json', $redcapWriteJSON, 'overwrite');
                        }
                    } catch (\Exception $e) {
                        echo 'Message: ' . $e->getMessage();
                    }
                }
            }
        }
        return TRUE;
    }


    /**
     * Used to get Activity log data from Fitbit server and store to configured repleating form
     */
    public function getLastNightActivityLog()
    {
        $record_id_field = REDCap::getRecordIdField();
        $this->fitbitClientId = $this->getProjectSetting("fitbit-client-id");
        $this->fitbitClientSecret = $this->getProjectSetting("fitbit-client-secret");
        $this->fitbitTokenURL = $this->getProjectSetting("fitbit-token-url");
        $this->fitbitRedirectURL =  $this->getProjectSetting("fitbit-redirect-url");
        $this->fitbitAccessTokenField = $this->getProjectSetting("access-token-field");
        $this->fitbitRefreshTokenField = $this->getProjectSetting("refresh-token-field");
        $this->fitbitActivityLogStoreField = $this->getProjectSetting("activitylog-store-field");
        $this->fitbitActivityLogRepeatingForm = $this->getProjectSetting("activitylogrepeating-form");
        $this->fitbitActivityLogDateField = $this->getProjectSetting("activitylog-date-field");

        if (
            isset($this->fitbitActivityLogStoreField) && !empty($this->fitbitActivityLogStoreField)
            && isset($this->fitbitActivityLogRepeatingForm) &&  !empty($this->fitbitActivityLogRepeatingForm)
            && isset($this->fitbitActivityLogDateField) && !empty($this->fitbitActivityLogDateField)
        ) {
            // everthing set so continue further
        } else {
            return FALSE;
        }

        $basicToken = "";
        $basicToken = base64_encode($this->fitbitClientId . ":" . $this->fitbitClientSecret);
        $filterLogic = "[" . $this->fitbitRefreshTokenField . "]" . " !=  ''";

        //Loop through all the participants who has refersh token in project database
        $readParams = array('project_id' => $this->getProjectId(), 'return_format' => 'array', 'fields' => array($record_id_field, $this->fitbitRefreshTokenField), 'filterLogic' => $filterLogic);
        $data = REDCap::getData($readParams);
        if (count($data) > 0) {
            foreach ($data as $recordid => $event) {
                foreach ($event as $eventid => $curr_record) {
                    //echo "##### :: " .  $curr_record[$this->fitbitRefreshTokenField];
                    try {
                        $client = new \GuzzleHttp\Client();
                        $result = [];
                        $response = $client->request('POST', $this->fitbitTokenURL, [
                            'form_params' => [
                                'refresh_token' => $curr_record[$this->fitbitRefreshTokenField],
                                'grant_type' => 'refresh_token'
                            ],
                            'headers' => [
                                'cache-control' => 'no-cache',
                                'content-type' => 'application/x-www-form-urlencoded',
                                'Authorization' => 'Basic ' . $basicToken
                            ]
                        ]);

                        if ($response->getStatusCode() == 200) {
                            $result = json_decode($response->getBody()->getContents(), true);
                            $writeDataArray = array();
                            $writeDataArray[$curr_record[$record_id_field]][$eventid][$record_id_field] = $curr_record[$record_id_field];
                            $writeDataArray[$curr_record[$record_id_field]][$eventid][$this->fitbitAccessTokenField] = $result['access_token'];
                            $writeDataArray[$curr_record[$record_id_field]][$eventid][$this->fitbitRefreshTokenField] = $result['refresh_token'];
                            $saveREDCapResponse = REDCap::saveData($this->getProjectId(), 'array', $writeDataArray, 'overwrite');
                        }

                        $yesterdayParamFormat = date('Y-m-d', strtotime("-1 days"));
                        $url = "https://api.fitbit.com/1/user/-/activities/date/" . $yesterdayParamFormat . ".json";
                        //$url =  "https://api.fitbit.com/1/user/-/activities/date/2021-10-11.json"

                        $activityLogResponse = $client->request('GET', $url, [
                            'headers' => [
                                'cache-control' => 'no-cache',
                                'accept' => 'application/json',
                                'Authorization' => 'Bearer ' . $result['access_token']
                            ]
                        ]);


                        if ($activityLogResponse->getStatusCode() == 200 && isset($yesterdayParamFormat)) {
                            $responseContent =  $activityLogResponse->getBody()->getContents();

                            $storeFormat = $this->getProjectSetting('store-format');
                            if ($storeFormat === 'fhir') {
                                $responseContent = $this->convertToFhirActivityObservation($responseContent, $curr_record[$record_id_field]);
                            }

                            $lastInstanceId = $this->getLastRepeatingFormInstance($curr_record[$record_id_field], $this->fitbitActivityLogRepeatingForm);
                            $redcapWriteJSONArray =  [
                                [
                                    "record_id"  => $curr_record[$record_id_field],
                                    "redcap_repeat_instrument" => $this->fitbitActivityLogRepeatingForm,
                                    "redcap_repeat_instance" => $lastInstanceId + 1,
                                    $this->fitbitActivityLogStoreField => $responseContent,
                                    $this->fitbitActivityLogDateField => $yesterdayParamFormat
                                ]
                            ];
                            //print_r($redcapWriteJSONArray);
                            $redcapWriteJSON = json_encode($redcapWriteJSONArray, JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE);
                            $redcapWriteJSONResponse = REDCap::saveData($this->getProjectId(), 'json', $redcapWriteJSON, 'overwrite');
                        }
                    } catch (\Exception $e) {
                        echo 'Message: ' . $e->getMessage();
                    }
                }
            }
        }
        return TRUE;
    }


    /**
     * Used to get Heart Rate log day level summary data from Fitbit server and store to configured repleating form
     */
    public function getLastDayHeartRateLog()
    {
        $record_id_field = REDCap::getRecordIdField();
        $this->fitbitClientId = $this->getProjectSetting("fitbit-client-id");
        $this->fitbitClientSecret = $this->getProjectSetting("fitbit-client-secret");
        $this->fitbitTokenURL = $this->getProjectSetting("fitbit-token-url");
        $this->fitbitRedirectURL =  $this->getProjectSetting("fitbit-redirect-url");
        $this->fitbitAccessTokenField = $this->getProjectSetting("access-token-field");
        $this->fitbitRefreshTokenField = $this->getProjectSetting("refresh-token-field");
        $this->fitbitHeartRateLogStoreField = $this->getProjectSetting("heartratelogrepeating-store-field");
        $this->fitbitHeartRateLogRepeatingForm = $this->getProjectSetting("heartratelogrepeating-form");
        $this->fitbitHeartRateLogDateField = $this->getProjectSetting("heartratelogrepeating-date-field");

        if (
            isset($this->fitbitHeartRateLogStoreField) && !empty($this->fitbitHeartRateLogStoreField)
            && isset($this->fitbitHeartRateLogRepeatingForm) &&  !empty($this->fitbitHeartRateLogRepeatingForm)
            && isset($this->fitbitHeartRateLogDateField) && !empty($this->fitbitHeartRateLogDateField)
        ) {
            // everthing set so continue further
        } else {
            return FALSE;
        }

        $basicToken = "";
        $basicToken = base64_encode($this->fitbitClientId . ":" . $this->fitbitClientSecret);
        $filterLogic = "[" . $this->fitbitRefreshTokenField . "]" . " !=  ''";

        //Loop through all the participants who has refersh token in project database
        $readParams = array('project_id' => $this->getProjectId(), 'return_format' => 'array', 'fields' => array($record_id_field, $this->fitbitRefreshTokenField), 'filterLogic' => $filterLogic);
        $data = REDCap::getData($readParams);
        if (count($data) > 0) {
            foreach ($data as $recordid => $event) {
                foreach ($event as $eventid => $curr_record) {
                    //echo "##### :: " .  $curr_record[$this->fitbitRefreshTokenField];
                    try {
                        $client = new \GuzzleHttp\Client();
                        $result = [];
                        $response = $client->request('POST', $this->fitbitTokenURL, [
                            'form_params' => [
                                'refresh_token' => $curr_record[$this->fitbitRefreshTokenField],
                                'grant_type' => 'refresh_token'
                            ],
                            'headers' => [
                                'cache-control' => 'no-cache',
                                'content-type' => 'application/x-www-form-urlencoded',
                                'Authorization' => 'Basic ' . $basicToken
                            ]
                        ]);

                        if ($response->getStatusCode() == 200) {
                            $result = json_decode($response->getBody()->getContents(), true);
                            $writeDataArray = array();
                            $writeDataArray[$curr_record[$record_id_field]][$eventid][$record_id_field] = $curr_record[$record_id_field];
                            $writeDataArray[$curr_record[$record_id_field]][$eventid][$this->fitbitAccessTokenField] = $result['access_token'];
                            $writeDataArray[$curr_record[$record_id_field]][$eventid][$this->fitbitRefreshTokenField] = $result['refresh_token'];
                            $saveREDCapResponse = REDCap::saveData($this->getProjectId(), 'array', $writeDataArray, 'overwrite');
                        }

                        $yesterdayParamFormat = date('Y-m-d', strtotime("-1 days"));
                        $url = "https://api.fitbit.com/1/user/-/activities/heart/date/" . $yesterdayParamFormat . "/1d.json";

                        $heartRateLogResponse = $client->request('GET', $url, [
                            'headers' => [
                                'cache-control' => 'no-cache',
                                'accept' => 'application/json',
                                'Authorization' => 'Bearer ' . $result['access_token']
                            ]
                        ]);


                        if ($heartRateLogResponse->getStatusCode() == 200 && isset($yesterdayParamFormat)) {
                            $responseContent =  $heartRateLogResponse->getBody()->getContents();

                            $storeFormat = $this->getProjectSetting('store-format');
                            if ($storeFormat === 'fhir') {
                                $responseContent = $this->convertToFhirHeartRateObservation($responseContent, $curr_record[$record_id_field]);
                            }

                            $lastInstanceId = $this->getLastRepeatingFormInstance($curr_record[$record_id_field], $this->fitbitHeartRateLogRepeatingForm);
                            $redcapWriteJSONArray =  [
                                [
                                    "record_id"  => $curr_record[$record_id_field],
                                    "redcap_repeat_instrument" => $this->fitbitHeartRateLogRepeatingForm,
                                    "redcap_repeat_instance" => $lastInstanceId + 1,
                                    $this->fitbitHeartRateLogStoreField => $responseContent,
                                    $this->fitbitHeartRateLogDateField => $yesterdayParamFormat
                                ]
                            ];
                            //print_r($redcapWriteJSONArray);
                            $redcapWriteJSON = json_encode($redcapWriteJSONArray, JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE);
                            $redcapWriteJSONResponse = REDCap::saveData($this->getProjectId(), 'json', $redcapWriteJSON, 'overwrite');
                            //print_r($redcapWriteJSONResponse);
                        }
                    } catch (\Exception $e) {
                        echo 'Message: ' . $e->getMessage();
                    }
                }
            }
        }
        return TRUE;
    }

    private function convertToFhirSleepObservation($rawJson, $record_id)
    {
        $data = json_decode($rawJson, true);
        if (!isset($data['sleep']) || count($data['sleep']) === 0) {
            return null;
        }
        $sleep = $data['sleep'][0];

        $observation = new FHIRObservation();
        $observation->setStatus('final');

        $categoryCoding = new FHIRCoding();
        $categoryCoding->setSystem('http://terminology.hl7.org/CodeSystem/observation-category');
        $categoryCoding->setCode('activity');
        $categoryCoding->setDisplay('Activity');
        $observation->addCategory(new FHIRCodeableConcept(['coding' => [$categoryCoding]]));

        $codeCoding = new FHIRCoding();
        $codeCoding->setSystem('http://loinc.org');
        $codeCoding->setCode('2480-2');
        $codeCoding->setDisplay('Sleep study, entire');
        $observation->setCode(new FHIRCodeableConcept(['coding' => [$codeCoding]]));

        $patientIdentifier = new FHIRIdentifier();
        $patientIdentifier->setSystem('urn:redcap:record-id');
        $patientIdentifier->setValue($record_id);
        $observation->setSubject(['identifier' => $patientIdentifier]);

        $period = new FHIRPeriod();
        $period->setStart(new FHIRDateTime($sleep['startTime']));
        $period->setEnd(new FHIRDateTime($sleep['endTime']));
        $observation->setEffectivePeriod($period);

        $efficiency = new FHIRObservation\FHIRObservationComponent();
        $efficiency->setCode(new FHIRCodeableConcept(['coding' => [new FHIRCoding(['system' => 'http://loinc.org', 'code' => '93832-6', 'display' => 'Sleep efficiency'])]]));
        $efficiency->setValueQuantity(new FHIRQuantity(['value' => new FHIRDecimal($sleep['efficiency']), 'unit' => '%', 'system' => 'http://unitsofmeasure.org', 'code' => '%']));
        $observation->addComponent($efficiency);

        $totalSleep = new FHIRObservation\FHIRObservationComponent();
        $totalSleep->setCode(new FHIRCodeableConcept(['coding' => [new FHIRCoding(['system' => 'http://loinc.org', 'code' => '93830-0', 'display' => 'Total sleep time'])]]));
        $totalSleep->setValueQuantity(new FHIRQuantity(['value' => new FHIRDecimal($sleep['minutesAsleep']), 'unit' => 'min', 'system' => 'http://unitsofmeasure.org', 'code' => 'min']));
        $observation->addComponent($totalSleep);

        $totalInBed = new FHIRObservation\FHIRObservationComponent();
        $totalInBed->setCode(new FHIRCodeableConcept(['coding' => [new FHIRCoding(['system' => 'http://loinc.org', 'code' => '93831-8', 'display' => 'Time in bed'])]]));
        $totalInBed->setValueQuantity(new FHIRQuantity(['value' => new FHIRDecimal($sleep['timeInBed']), 'unit' => 'min', 'system' => 'http://unitsofmeasure.org', 'code' => 'min']));
        $observation->addComponent($totalInBed);

        return json_encode($observation, JSON_PRETTY_PRINT);
    }

    private function convertToFhirActivityObservation($rawJson, $record_id)
    {
        $data = json_decode($rawJson, true);
        if (!isset($data['summary'])) {
            return null;
        }
        $summary = $data['summary'];

        $observation = new FHIRObservation();
        $observation->setStatus('final');

        $categoryCoding = new FHIRCoding();
        $categoryCoding->setSystem('http://terminology.hl7.org/CodeSystem/observation-category');
        $categoryCoding->setCode('activity');
        $categoryCoding->setDisplay('Activity');
        $observation->addCategory(new FHIRCodeableConcept(['coding' => [$categoryCoding]]));

        $codeCoding = new FHIRCoding();
        $codeCoding->setSystem('http://loinc.org');
        $codeCoding->setCode('41950-7');
        $codeCoding->setDisplay('Number of steps in 24 hour Measured');
        $observation->setCode(new FHIRCodeableConcept(['coding' => [$codeCoding]]));

        $patientIdentifier = new FHIRIdentifier();
        $patientIdentifier->setSystem('urn:redcap:record-id');
        $patientIdentifier->setValue($record_id);
        $observation->setSubject(['identifier' => $patientIdentifier]);

        $steps = new FHIRObservation\FHIRObservationComponent();
        $steps->setCode(new FHIRCodeableConcept(['coding' => [new FHIRCoding(['system' => 'http://loinc.org', 'code' => '41950-7', 'display' => 'Number of steps in 24 hour Measured'])]]));
        $steps->setValueQuantity(new FHIRQuantity(['value' => new FHIRDecimal($summary['steps']), 'unit' => 'steps', 'system' => 'http://unitsofmeasure.org', 'code' => '{steps}']));
        $observation->addComponent($steps);

        $calories = new FHIRObservation\FHIRObservationComponent();
        $calories->setCode(new FHIRCodeableConcept(['coding' => [new FHIRCoding(['system' => 'http://loinc.org', 'code' => '41949-9', 'display' => 'Calories burned in 24 hour Measured'])]]));
        $calories->setValueQuantity(new FHIRQuantity(['value' => new FHIRDecimal($summary['caloriesOut']), 'unit' => 'kcal', 'system' => 'http://unitsofmeasure.org', 'code' => 'kcal']));
        $observation->addComponent($calories);

        foreach ($summary['distances'] as $distance) {
            $distComponent = new FHIRObservation\FHIRObservationComponent();
            $distComponent->setCode(new FHIRCodeableConcept(['coding' => [new FHIRCoding(['system' => 'urn:fitbit:activity', 'code' => $distance['activity'], 'display' => 'Distance for '.$distance['activity'] ])]]));
            $distComponent->setValueQuantity(new FHIRQuantity(['value' => new FHIRDecimal($distance['distance']), 'unit' => 'km', 'system' => 'http://unitsofmeasure.org', 'code' => 'km']));
            $observation->addComponent($distComponent);
        }

        return json_encode($observation, JSON_PRETTY_PRINT);
    }

    private function convertToFhirHeartRateObservation($rawJson, $record_id)
    {
        $data = json_decode($rawJson, true);
        if (!isset($data['activities-heart']) || count($data['activities-heart']) === 0) {
            return null;
        }
        $heart = $data['activities-heart'][0]['value'];

        $observation = new FHIRObservation();
        $observation->setStatus('final');

        $categoryCoding = new FHIRCoding();
        $categoryCoding->setSystem('http://terminology.hl7.org/CodeSystem/observation-category');
        $categoryCoding->setCode('vital-signs');
        $categoryCoding->setDisplay('Vital Signs');
        $observation->addCategory(new FHIRCodeableConcept(['coding' => [$categoryCoding]]));

        $codeCoding = new FHIRCoding();
        $codeCoding->setSystem('http://loinc.org');
        $codeCoding->setCode('8867-4');
        $codeCoding->setDisplay('Heart rate');
        $observation->setCode(new FHIRCodeableConcept(['coding' => [$codeCoding]]));

        $patientIdentifier = new FHIRIdentifier();
        $patientIdentifier->setSystem('urn:redcap:record-id');
        $patientIdentifier->setValue($record_id);
        $observation->setSubject(['identifier' => $patientIdentifier]);

        if (isset($heart['restingHeartRate'])) {
            $resting = new FHIRObservation\FHIRObservationComponent();
            $resting->setCode(new FHIRCodeableConcept(['coding' => [new FHIRCoding(['system' => 'http://loinc.org', 'code' => '40443-4', 'display' => 'Resting heart rate'])]]));
            $resting->setValueQuantity(new FHIRQuantity(['value' => new FHIRDecimal($heart['restingHeartRate']), 'unit' => 'beats/minute', 'system' => 'http://unitsofmeasure.org', 'code' => '/min']));
            $observation->addComponent($resting);
        }

        foreach ($heart['heartRateZones'] as $zone) {
            $zoneComponent = new FHIRObservation\FHIRObservationComponent();
            $zoneComponent->setCode(new FHIRCodeableConcept(['coding' => [new FHIRCoding(['system' => 'urn:fitbit:heartrate:zone', 'code' => $zone['name'], 'display' => 'Time in '.$zone['name'].' zone' ])]]));
            $zoneComponent->setValueQuantity(new FHIRQuantity(['value' => new FHIRDecimal($zone['minutes']), 'unit' => 'min', 'system' => 'http://unitsofmeasure.org', 'code' => 'min']));
            $observation->addComponent($zoneComponent);
        }

        return json_encode($observation, JSON_PRETTY_PRINT);
    }


    /**
     * Used to get last repating form instance number to generate next instance
     */
    private function getLastRepeatingFormInstance($record_id, $repeatingForm)
    {
        $default = 0;
        $record_id_field = REDCap::getRecordIdField();
        if (isset($repeatingForm) && !empty($repeatingForm)) {
            //Loop through all the repeating form instances to find max value
            $readParams = array('project_id' => $this->getProjectId(), 'records' => array($record_id), 'return_format' => 'json', 'fields' => array($record_id_field, $repeatingForm . "_complete"));
            $jsonData = REDCap::getData($readParams);
            if (!empty($jsonData)) {
                $dataArr = json_decode($jsonData, true);
                foreach ($dataArr as $keyIndex => $data) {
                    if (isset($data["redcap_repeat_instance"]) && !empty($data["redcap_repeat_instance"])) {
                        if ($data["redcap_repeat_instance"] > $default) {
                            $default = $data["redcap_repeat_instance"];
                        }
                    }
                }
            }
        }
        return $default;
    }
}
