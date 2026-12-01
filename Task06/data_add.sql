PRAGMA foreign_keys = ON;

BEGIN TRANSACTION;

INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id) VALUES
('Данила', 'Шачинов', 'zxcursy0@gmail.com', 'male', date('now'), (SELECT id FROM occupations WHERE name = 'student')),
('Эвинир', 'Ариков', 'arikov.evinir@example.com', 'male', date('now'), (SELECT id FROM occupations WHERE name = 'student')),
('Станислав', 'Батюков', 'batyukov.stanislav@example.com', 'male', date('now'), (SELECT id FROM occupations WHERE name = 'student')),
('Егор', 'Пятаев', 'pyataev.egor@example.com', 'male', date('now'), (SELECT id FROM occupations WHERE name = 'student')),
('Вадим', 'Ротанов', 'rotanov.vadim@example.com', 'male', date('now'), (SELECT id FROM occupations WHERE name = 'student'));

INSERT INTO movies (title, year) VALUES
('Dune: Part Two', 2024),
('Oppenheimer', 2023),
('The Holdovers', 2023);

INSERT INTO movie_genres (movie_id, genre_id) VALUES
((SELECT id FROM movies WHERE title = 'Dune: Part Two' AND year = 2024), (SELECT id FROM genres WHERE name = 'Sci-Fi')),
((SELECT id FROM movies WHERE title = 'Oppenheimer' AND year = 2023), (SELECT id FROM genres WHERE name = 'Drama')),
((SELECT id FROM movies WHERE title = 'The Holdovers' AND year = 2023), (SELECT id FROM genres WHERE name = 'Comedy'));

INSERT INTO ratings (user_id, movie_id, rating, timestamp) VALUES
((SELECT id FROM users WHERE email = 'zxcursy0@gmail.com'), (SELECT id FROM movies WHERE title = 'Dune: Part Two' AND year = 2024), 5.0, strftime('%s', 'now')),
((SELECT id FROM users WHERE email = 'zxcursy0@gmail.com'), (SELECT id FROM movies WHERE title = 'Oppenheimer' AND year = 2023), 4.5, strftime('%s', 'now')),
((SELECT id FROM users WHERE email = 'zxcursy0@gmail.com'), (SELECT id FROM movies WHERE title = 'The Holdovers' AND year = 2023), 4.0, strftime('%s', 'now'));

COMMIT;
