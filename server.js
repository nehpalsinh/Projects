const express = require('express');
const path = require('path');
const mysql = require('mysql2/promise');

const app = express();
app.use(express.json());
app.use((req, res, next) => {
  if (path.extname(req.path).toLowerCase() === '.php') {
    return res.sendStatus(404);
  }
  next();
});
app.use(express.static(path.join(__dirname)));

const pool = mysql.createPool({
  host: process.env.DB_HOST || 'localhost',
  user: process.env.DB_USER || 'root',
  password: process.env.DB_PASSWORD || '',
  database: process.env.DB_NAME || 'restaurant',
  waitForConnections: true,
  connectionLimit: 10
});

app.post('/api/reservation', (req, res) => {
  const { name, email, phone, members, time, type, requests } = req.body;

  pool.execute(
    `INSERT INTO reservations (name, email, phone, members, time, type, requests)
     VALUES (?, ?, ?, ?, ?, ?, ?)`,
    [name, email, phone, members, time, type, requests || null]
  )
    .then(() => res.json({ success: true, message: 'Reservation saved' }))
    .catch((error) => {
      console.error('Reservation database error:', error.message);
      res.status(500).json({ success: false, message: 'Reservation save nahi hui' });
    });
});

const port = process.env.PORT || 3000;
app.listen(port, () => {
  console.log(`Server running on http://localhost:${port}`);
});