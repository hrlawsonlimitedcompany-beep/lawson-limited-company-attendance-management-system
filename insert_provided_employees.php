<?php
require_once 'database.php';









// Provided departments array
$departments = [
  "Administration","Security","General Supervisors and Technicians","Drivers","Packaging 1", "Packaging 2", "Packaging 3", "Sales",
  "Blowing 1", "Blowing 2", "Blowing 3",
  "Blending and Alcohol 1", "Blending and Alcohol 2", "Medicine","Filling Line 1","Filling Line 2","Filling Line 3",
  "Kitchen", "Concentrate", "Sanitation","Technicians"
];

// Provided departmentEmployees object (converted to PHP associative array)
$departmentEmployees = [
  "Administration" => ["Oteng Princilla","Adinu Mary","Owusu-Ansah Edmund","Opoku Clinton","Asare Godfred","Baah Acheamfour Prince Snr.",
  "Ahmed Ibrahim Sheikh","Brown Rebecca","Ahenkan Anthony Akowuah","Osei-Bonsu Francis","Anarfi Michael","Owusu Prince Junior","Opoku Awuah Emmanuel Shane","Agyapong Abigail","Andoh-Dehyie Nana Freeman","Agyei Emmanuel","Larbi Millicent Yeboah","Owusu Cosby Asare","Amoakohene Rita"],
  "Packaging 1" => ["Mensah Mary(S)","Opoku Elizabeth(A.S)","Frimpong Clement(A.S)","Aggrey Victoria","Azundem Ruth","Amankwah Mavis","Odubanjo Praise","Oppong Janet","Manu Sandra","Asare Benedicta","Adomah Felicia","Adusei Serwaa Regina","Aha Josephine","Nyameye Arthur Lily","Antwi Stephen","Mensah Godfred","Serwaa Abrokwaa Evelyn","Badu Yeboah Michael","Asiamah Mintah Derrick","Coffie Love","Owusu Naomi","Akwasi Gyamfi Ransford","Dede Lartey Elizabeth","Yeboah Matilda","Dwumfour Kelvin",
  "Anokyewaa Maud","Coffie Leticia","Asare Rosemond","Peprah Aseiduwaah Margaret","Frimpong Mavis","Ansere Christiana","Pokuaa Dorothy","Baffoah Ernestina","Frimpong Owusu Prince","Obiri Yeboah Gregory","Kelvin Okyere","Kelvin Asamoah","Asamoah Millicent Jnr","Adu-Gyamfi Ebenezer","Eli Sakah Isaiah","Seidu Yasmine","Asamoah Tony Boateng","Appiah Gilbert","Antwi Boasiako Dickson","Mensah Kwaku Francis","Owusu Adu Denzel","Agyei-Yeboah Amos","Gyamfi Dorothy","Amankwah Mavis","Owusu Adu Denzel","Agyei Benjamin","Nyarko Alberta"],
  "Packaging 2" => ["Adams Nyanor Fati(S)","Adu Benjamin(A.S)","Ama Achiaa(A.S)","Amofa Eric De-graft","Antwi Gyau Elijah","Antwi Thomas","Brenyah Augustine","Nyame Isaac","Ofori Peter","Kyei Darko Isaac","Yeboah Gilbert","Darko Amoah Sharlotte","Aidoo Emmanuella","Adusei Lydia","Adu Boahen Augustina","Anarfi Angela","Agyei Juliet","Bonsu Mary","Forson Jessica","Foriwaa Juliet","Kwarteng Janet","Oforiwaa Gifty","Owusu Ataa Joana","Pokuaa Portia","Yenbon Gloria","Forkuo Constance","Opoku Elizabeth","Nyarko Faustina","Twumwaa Margaret","Owusu Obeng Benjamin","Opoku Jeffery",
    "Asare Frederick","Frimpong Michael","Amankwaa Benedicta","Fosua Theresa","Boakye Vivian","Serwaa Juliet","Boateng Frank Owusu","Oppong Boakye Francis","Ansah Emmanuel","Boateng Michael","Mensah Christian","Afrifa Ebenezer","Pokuaah Sarah"],
  "Packaging 3" => ["Ware Ophelia(S)","Mohammed Rashida(A.S)","Owusu Kwabena Agyapong(A.S)","Abanga Portia","Agyemang Esther","Fosuaa Alice","Adu Gyamfi Eva","Ampomaa Rita","Bemah Esther","Boakye Philipa","Kyei Baffour Beatrice","Donkor Ruth","Sore Dorothy","Kossoh Portia","Frimpong Grace","Asumadu Hannah","Issahaku Damigu","Appentichaab Millicent","Osei Dufie Constance","Twumasi Hagar","Frimpomaa Comfort","Antwiwaa Deborah","Karim Marusha","Antwi Alex","Enock Kusi","Adu Asamoah Samuel","Owusu Amankwah Michael","Kwaah Justice","Sarpong Richard","Ampomaa Bridget","Dadzie John Owura Agyekum",
    "Anima Rebecca","Afriyie Harriet","Addy Genevieve","Addai Syntyche","Achiaa Comfort","Owusu Rosemary","Addo Augustina","Agyare Gloria","Amankwah Sandra","Addai-Wusu Albert","Adom Francis","Gyamfi Effah Desmond","Mensah Adu Joseph","Oduro Francis","Abubakari Hadi Zibo","Arhin Daniel","Boateng Moses","Oppong Peter","Nsiah Douglas","Agyei Isaac Kwakye","Abrokwah Eric Acquah","Amponsah Isaac","Anane Leticia","Boateng Moses","Oppong Peter","Nsiah Douglas"],
  "Sales" => ["Peprah Kwasi(S)","Ohene Sammy Joseph","Anim Mante Emmanuel","Asare Michael Yeboah","Ofori Opoku Elvis","Manu Bright","Karikari Daniel Gyimah","Peprah Ernest","Brown Justice Henry","Adjei Bampo Gideon","Sam John Kwame","Tsoekem Zida","Sarpong Stephen","Owusu Mensah Brampah","Amofa Ernest Peprah"],
  "Blowing 1" => ["Afful Rosemary(S)","Serwaa Beatrice","Obeng Bright","Krahina Grace","Amofa Abigail","Baafi-Asare Cosmos","Achiaa Juliana","Asamoah Duah Doris","Asare Emmanuel","Boadu Fredrick","Marfo Antoanette",
  "Agyapong Gifty","Nyarko Gladys Ataa Junior","Zakaria Saani","Owusu Achiamaa Christabel","Kumah Sylvester Edem","Asiamah Daniela","Adoma Augustina"],
  "Blowing 2" => ["Osei Dickson(S)","Osei Bonsu Samuel","Ibrahim Sakina","Abeile Sagwulu Magnus","Tuffour Freda serwaa","Manu Grace","Anome Frank","Peprah Felicia","Adarkwa Erica Duruwaa","Boateng Martha","Frimpong Jennifer","Yeboah Bernice","Amoah Terry Alexander","Hardin Ayim Jnr"],
  "Blowing 3" => ["Ansere Aborah Ransford(S)","Ampratwum Akwasi","Boateng Bernard Kwaku","Boakye Abigail","Baffour Bismark","Frimpong Millicent Serwaa","Boateng Sarah","Anim Priscilla","Agyei Audrey Elizabeth","Amadu Grace","Sarfo Regina","Marfo Mary","Prempeh Emmanuel","Aidoo Mensah Priscilla","Odame Magdalene"],
  "Blending and Alcohol 1" => ["Mensah Baffour Williams(S)","Opoku Solomon(A.S)","Osei Alexander","Adjei Owusu Seth","Boateng Dereck","Adjei Blessing","Kyerewaa Sandra","Asare Tweneboah Bernard","Gyaw Boateng Moses","Salifu Nasim","Adjei Godfred","Mensah Bonsu Emmanuel","Appiah Augustina"],
  "Blending and Alcohol 2" => ["Oppong Boateng(S)","Oppong Christopher(A.S)","Mohammed Ganiyu","Nketiah Godfred","Osei Asibey Benjamin","Anim Mante Emmanuel","Osei Ebenezer","Nti Afoakwa Rabbi","Acheampong Joseph","Manu Gladys","Serwaa Veronica","Opoku Frimpong Anita","Donkor Bright","Asare Kwabena","Doe Angela"],
  "Drivers" => ["Laminu Abdul Rahman","Afrifa Akwasi","Ofori Godfred","Dordere Charles","Boateng Samuel","Appiah Joshua","Idun Kofi","Nyanor Akwasi","Nyamekye Kwaku Peter","Ferguson Emmanuel","Mawuli Joseph","Adu Akwasi","Boateng Dennis","Owusu Yaw","Attobrah Evelyn","Asiedu Ayenzu Seth","Yeboah Isaac","Gyedu Seth Nkansah","Antwi Foster","Avor Emmanuel","Baffoe Abubakar Kofi","Boadu Kankam","Nyamekye Emmanuel","Antwi Evans"],
  "Filling Line 1" => ["Acheampong Evans(S)","Adu Mansah Grace","Mansah Abigail","Pokuaa Lydia Hajiata","Oppong Asante Evans","Adu Luther King Kofi","Adusei Michael","Boadu Christian","Manu Dorothy","Amankwaah Yeboah Frank","Pokuah Ophelia","Owusu Mary","Nkrumah Adjei Benjamin","Yeboah Solomon","Owusu Bernice","Frimpong Yaw Eric"],
  "Filling Line 2" => ["Osei Emmanuel","Addai Prenperh Benjamin","Sarfo Samuel","Donkor Mabel","Alofa Winnifred","Amankwaah Vera","Konadu Gladys","Donkor Sandra","Tetteh Sarah","Kyei Baffour Carolina","John Jarben"],
  "Filling Line 3" => ["Owusu Justice(S)","Yindug Gifty","Antwi-Agyei Daniel","Yawson Frank","Anning Harriet","Nkansah Maxwell","Ampomah Erica","Yeboah Sarah","Opoku Stephen","Pabi Abigail","Abubakari Ibrahim"],
  "Medicine" => ["Agyemang Elizabeth(S)","Bonaa Charlotte(A.S)","Oppong Rosemond","Adams Sadia","Mohammed Fauzia","Agyekum Tabi Winfred","Duku Daina","Ahlidza Regina","Akrugu Agnes","Osei Ruth","Afia Pokuaa Mabel","Addo Mirekuwaa Priscilla","Ammisah Abigail","Adjeibea Florence","Asamoah Gideon","Kessewaa Diana Adepa","Afriyie Lilian","Agyeiwaa Elizabeth","Opoku Priscilla Mensah","Adu Charlotte","Adobea Edith","Asare Harrison","Annobil Georgina","Owusu Ansah Bright"],
  "Sanitation" => ["Bannor Christiana(S)","Oppong Estel","Arthur Priscilla","Kusiwaa Sylvia Boadu","Abubakar Sadeeq Rahinatu","Owusu Konadu Victoria","Boatemaa Millicent Owusu","Naa Mantey Evelyn","Yaa Agyeiwaa"],
  "Kitchen" => ["Sarfowaa Cecilia(S)","Frema Hannah(A.S)","Bagu Florence Mawena","Afrakoma Dorothy","Pokua Diana","Pokua Leticia","Adusei Patricia","Ababio Nancy","Essel Ebenezer","Boateng Vivian","Owusu Bempah","Augustine Yeimbe"],
  "Concentrate" => ["Acheampong Ernest(S)","Nyame Abraham(A.S)","Boadu Yeboah Augustine","Asare Clinton","Ibrahim Latifatu","Kumi Rita","Brown Adams"],
  "Security" => ["Ampah Patrick","Donkor Daniel","Obeng Alex","Boakye Ankrah","Osei Linda","Sarpong Alfred","Mohammed Yasimen","Obeng Ruth","Frimpong Ebenezer Akwasi","Ntim Yaw Diskson","Boateng Akuamoah Ohene","Essel Clifford Justice","Owusu Samuel","Arthur Bismark","Frimpong Daniel Kofi",  "Acheampong Frederick","Adu Mensah Stephen","Kwashie Michael Kwaku","Boateng Shadrack Junior"],
  "General Supervisors and Technicians" => ["Nyarko Hagar(Packaging)","Amankwah Kingsley(Blending)","Addor Daniel(Engineer)","Appiah Daniel(Operator)","Achiaama Christiana","Addae Smith Collins(Medicine)","Awuah Evans(Electrician)","Arthur Darko James(Plumber)"],

  "Technicians" => ["Frimpong Rijkaard","Aboagye Ebenezer"],

];

// Function to insert department if not exists and get ID
function getOrInsertDepartment($pdo, $deptName) {
    // Insert ignore
    $insertDept = "INSERT IGNORE INTO departments (name) VALUES (?)";
    $stmt = $pdo->prepare($insertDept);
    $stmt->execute([$deptName]);

    // Get ID
    $selectDept = "SELECT id FROM departments WHERE name = ?";
    $stmt = $pdo->prepare($selectDept);
    $stmt->execute([$deptName]);
    $result = $stmt->fetch();
    return $result['id'];
}

// Function to insert employees
function insertEmployees($pdo, $deptId, $employees) {
    $insertEmp = "INSERT IGNORE INTO employees (name, department_id) VALUES (?, ?)";
    $stmt = $pdo->prepare($insertEmp);
    foreach ($employees as $emp) {
        $stmt->execute([$emp, $deptId]);
    }
}

// Process each department
foreach ($departments as $dept) {
    if (isset($departmentEmployees[$dept])) {
        $deptId = getOrInsertDepartment($pdo, $dept);
        insertEmployees($pdo, $deptId, $departmentEmployees[$dept]);
        echo "Processed department: $dept with " . count($departmentEmployees[$dept]) . " employees<br>";
    }
}

echo "<br>All provided employees have been inserted (duplicates ignored) successfully!";
echo "<br><a href='index.php'>Return to Attendance Tracker</a>";
?>
