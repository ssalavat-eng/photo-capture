if(isset($_POST['hkSearch'],$_POST['studentId']) && $_POST['hkSearch'] === 'doIt' && hasPermission($userPermissions, 'search')){
    $response = array('status' => 0,);
    $hkStudentId = trim($_POST['studentId']);
    if(is_numeric($hkStudentId)){
        // Get student data
        $sql = "SELECT -- Reducted -- WHERE student = ?";
        $stmt = mysqli_prepare($link, $sql);

        mysqli_stmt_bind_param($stmt, 's', $hkStudentId);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        if ($result && mysqli_num_rows($result) === 1) {
            $row = mysqli_fetch_assoc($result);
            $response['status'] = 1;
            $response['student'] = $row['stName'];
        } else {
            $response['msg'] = $lang === 1 ? 'სტუდენტი ვერ მოიძებნა! შეამოწმეთ სტუდენტის ID და სცადეთ თავიდან!':'Failed to find student! Check student ID and try again!';
        }
    } else {
        $response['msg'] = $lang === 1 ? 'შეცდომა! სტუდენტის საიდენტიფიკაციო ნომერი არასწორია! სცადეთ თავიდან.':'Error! Student ID is incorrect! Try again.';
    }

    header('Content-Type: application/json');
    echo json_encode($response,JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    exit();
}

// get photo from HikCentral
if(isset($_POST['hkFetchPhoto'],$_POST['studentId']) && $_POST['hkFetchPhoto'] === 'doIt' && hasPermission($userPermissions, 'fetch')){
    $response = array('status' => 0,);
    $hkStudentId = trim($_POST['studentId']);
    if(is_numeric($hkStudentId)){
        // Get student data
        $sql = "SELECT -- Reducted -- WHERE student = ?";
        $stmt = mysqli_prepare($link, $sql);

        mysqli_stmt_bind_param($stmt, 's', $hkStudentId);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        if ($result && mysqli_num_rows($result) === 1) {

            // get parameters from DB
            $paramsResult = mysqli_query($link, " SELECT -- Reducted -- WHERE parameter IN ('turnstile_app_key', 'turnstile_app_secret') ");
            if($paramsResult){
                $appKey = null;
                $appSecret = null;
                $hosts = [];
                while ($row = mysqli_fetch_assoc($paramsResult)) {
                    if($row['parameter'] === 'turnstile_app_key'){ $appKey = $row['value']; }
                    if($row['parameter'] === 'turnstile_app_secret'){ $appSecret = $row['value']; }
                    $params[$row['parameter']] = $row['value'];
                }
                mysqli_free_result($paramsResult);

                $hostsResult = mysqli_query($link, "SELECT host FROM host_db ORDER BY priority ");
                if (mysqli_num_rows($hostsResult) > 0) {
                    while ($row = mysqli_fetch_assoc($hostsResult)) {
                        $hosts[] = $row['host'];
                    }
                }
                mysqli_free_result($hostsResult);

                if (!$appKey || !$appSecret || empty($hosts)) {
                    $response['msg'] = $lang === 1 ? 'შეცდომა 2! ტურნიკეტთან დასაკავშირებლად საჭირო პარამეტრები არ არის მითითებული':'Error 2! Required parameters to connect to turnstile are missing';
                } else {
                    require_once __DIR__ . '/HikCentralClient.php';

                    try {
                        $hikClient = new HikCentralClient($hosts, $appKey, $appSecret);

                        $binary = $hikClient->getStudentPhotoBinary($hkStudentId);
                        $hasPhoto = !empty($binary) && $binary !== 'null';

                        if ($hasPhoto){
                            $response['status'] = 1;
                            $response['photo'] = base64_encode($binary);
                        } else {
                            $response['photo'] = null;
                            $response['msg'] = $lang === 1 ? 'ფოტო ტურნიკეტში ვერ მოიძებნა!':'Photo has not found in turnstile!';
                        }
                    } catch (\Throwable $e) {
                        $response['msg'] = $lang === 1 ? 'Turnstile-ის სერვერთან მოთხოვნის გაგზავნა ვერ მოხერხდა!':'Failed to query turnstile server!';
                    }
                }
            } else {
                $response['msg'] = $lang === 1 ? 'შეცდომა 1! ტურნიკეტთან დასაკავშირებლად საჭირო პარამეტრები არ არის მითითებული':'Error 1! Required parameters to connect to turnstile are missing';
            }
        } else {
            $response['msg'] = $lang === 1 ? 'შეცდომა! სტუდენტის საიდენტიფიკაციო ნომერი არასწორია! სცადეთ თავიდან.':'Error! Student ID is incorrect! Try again.';
        }
        mysqli_free_result($result);
    } else {
        $response['msg'] = $lang === 1 ? 'შეცდომა! სტუდენტის საიდენტიფიკაციო ნომერი არასწორია! სცადეთ თავიდან.':'Error! Student ID is incorrect! Try again.';
    }

    header('Content-Type: application/json');
    echo json_encode($response,JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    exit();
}

if(isset($_POST['hkUploadPhoto'],$_POST['studentId'],$_POST['image']) && $_POST['hkUploadPhoto'] === 'doIt' && hasPermission($userPermissions, 'update')){
    $response = array('status' => 0,);

    $hkStudentId = trim((string)$_POST['studentId']);
    $rawBase64 = $_POST['image'];
    if(is_numeric($hkStudentId)) {
        // Get student data
        $sql = "SELECT id FROM --Reducted-- WHERE student = ?";
        $stmt = mysqli_prepare($link, $sql);

        mysqli_stmt_bind_param($stmt, 's', $hkStudentId);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        if ($result && mysqli_num_rows($result) === 1) {

            if (preg_match('/^data:image\/(\w+);base64,/', $rawBase64)) {
                $rawBase64 = substr($rawBase64, strpos($rawBase64, ',') + 1);
            }

            $cleanBase64 = str_replace(' ', '+', preg_replace('/\s+/', '', $rawBase64));

            $binaryImage = base64_decode($cleanBase64, true);
            if ($binaryImage === false || strlen($binaryImage) < 1024) {
                $response['msg'] = $lang === 1 ? 'შეცდომა! არასწორი ან ზედმეტად მცირე ზომის გამოსახულების მონაცემები.' : 'Error! Invalid or undersized image payload';
            } else {
                $gdResource = @imagecreatefromstring($binaryImage);
                if ($gdResource === false) {
                    $response['msg'] = $lang === 1 ? 'შეცდომა! მონაცემები არ წარმოადგენს JPEG/PNG ფორმატის ვალიდურ გამოსახულებას.' : 'Error! Payload is not a valid JPEG/PNG image.';
                } else {
                    imagedestroy($gdResource);
                    // get parameters from DB
                    $paramsResult = mysqli_query($link, " SELECT -- Reducted -- WHERE parameter IN ('turnstile_app_key', 'turnstile_app_secret') ");
                    if($paramsResult) {
                        $appKey = null;
                        $appSecret = null;
                        $hosts = [];
                        while ($row = mysqli_fetch_assoc($paramsResult)) {
                            if ($row['parameter'] === 'turnstile_app_key') {
                                $appKey = $row['value'];
                            }
                            if ($row['parameter'] === 'turnstile_app_secret') {
                                $appSecret = $row['value'];
                            }
                            $params[$row['parameter']] = $row['value'];
                        }
                        mysqli_free_result($paramsResult);

                        $hostsResult = mysqli_query($link, "SELECT host FROM host_db ORDER BY priority ");
                        if (mysqli_num_rows($hostsResult) > 0) {
                            while ($row = mysqli_fetch_assoc($hostsResult)) {
                                $hosts[] = $row['host'];
                            }
                        }
                        mysqli_free_result($hostsResult);

                        if (!$appKey || !$appSecret || empty($hosts)) {
                            $response['msg'] = $lang === 1 ? 'შეცდომა 2! ტურნიკეტთან დასაკავშირებლად საჭირო პარამეტრები არ არის მითითებული' : 'Error 2! Required parameters to connect to turnstile are missing';
                        } else {
                            require_once __DIR__ . '/HikCentralClient.php';

                            try {
                                // 3. Directly instantiate HikCentralClient without cache
                                $hikClient = new HikCentralClient(
                                    $hosts,
                                    $appKey,
                                    $appSecret
                                );
                                // 4. Send photo directly to HikCentral API
                                $success = $hikClient->uploadStudentPhoto($hkStudentId, $cleanBase64);

                                if ($success) {
                                    $response['status'] = 1;
                                } else {
                                    $response['msg'] = $lang === 1 ? 'შეცდომა! HikCentral-მა უარყო სახის ატვირთვის მოთხოვნა.':'Error! HikCentral rejected the face upload request.';
                                }

                            } catch (\Throwable $e) {
                                $response['msg'] = 'Internal server error: ' . $e->getMessage();
                            }

                        }
                    } else {
                        $response['msg'] = $lang === 1 ? 'შეცდომა 1! ტურნიკეტთან დასაკავშირებლად საჭირო პარამეტრები არ არის მითითებული':'Error 1! Required parameters to connect to turnstile are missing';
                    }
                } // check if it is valid image
            } // check binary image
        }
    }


    header('Content-Type: application/json');
    echo json_encode($response,JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    exit();
}
