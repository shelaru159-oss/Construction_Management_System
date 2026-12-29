import fs from 'node:fs';
import path from 'node:path';
import { openDatabase } from './db.js';
import { migrations } from './migrations.js';

fs.mkdirSync(path.dirname(process.env.DB_FILE || 'data/buildtrack.sqlite'), { recursive: true });
const db = openDatabase();
try {
  db.exec(migrations.replace('TEXT NOT NOT NULL', 'TEXT NOT NULL'));
  console.log('Migration completed');
} finally {
  db.close();
}
