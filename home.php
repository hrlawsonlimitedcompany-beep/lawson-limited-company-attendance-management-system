<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>

    <style>
        *{
            padding:0;
            margin:0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;

        }
        body{
            width: 100vw;
            height:100vh;
            background:linear-gradient(rgba(0,0,0,0.5),rgba(0,0,0,0.7)),url('LLC logo.png');
            background-repeat:no-repeat;
            background-position:center;
            background-size:cover;
        }
        .contain{
            width: 100%;
            display:flex;
            flex-direction:column;
            gap:300px;
        }
        header{
            display:flex;
            justify-content:space-between;
            align-items: center;
            padding: 15px 20px;
            background: rgba(90, 196, 131, 0.99);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
        }
        ul{
            list-style: none;
            color:black;
            display:flex;
            gap:20px;
            padding:6px;
        }
        h1{
            padding:5px;
            /* border:1px solid whitesmoke; */
            text-align:center;
            border-radius:5px;
            color:white;
        }
    ul a{
            text-decoration:none;
            border:2px solid #fff;
            padding: 10px 20px;
            text-align:center;
            border-radius:25px;
            color:#fff;
            background: rgba(255, 255, 255, 0.1);
            font-weight: bold;
            transition: all 0.3s ease;
        }
        ul a:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
        }
        .cn{
            height:100%;
            width: fit-content;
            display:flex;
            justify-self:center;
            align-self:center;
            color:white;
        }
        span{
            font-size:40px;
            font-weight:bold;
            text-align:center;
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.7);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .contain {
                gap: 150px;
            }
            header {
                
                gap: 10px;
                padding: 10px 15px;
                display:flex;
                width: 100%;
                border:1px solid rgba(255, 255, 255, 0.2);
                background: rgba(90, 196, 131, 0.9);
            }
            h1 {
                font-size: 24px;
            }
            ul {
                gap: 15px;
            }
            ul a {
                padding: 8px 16px;
                font-size: 14px;
                width: fit-content;
            }
            .cn span {
                font-size: 28px;
                text-align: center;
            }
        }

        @media (max-width: 480px) {
            header {
                padding: 8px 10px;
            }
            h1 {
                font-size: 20px;
            }
            ul {
                gap: 10px;
            }
            ul a {
                padding: 6px 12px;
                font-size: 12px;
            }
            .cn span {
                font-size: 24px;
            }
        }
    </style>
</head>
<body>
    <div class="contain">
        <header>
            <h1>LLC</h1>
            <ul>
                <a href="login.php"><li>Login</li></a>
                <a href="register.php"><li>Register</li></a>
    </ul>
        </header>
        <div class="cn">
            <span>ATTENDANCE MANAGEMENT <br> SYSTEM</span>
        </div>
    </div>
</body>
</html>