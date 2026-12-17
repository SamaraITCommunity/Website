CREATE TABLE profile.profession (
    id varchar(64) PRIMARY KEY CHECK (id ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
    label text NOT NULL CHECK (btrim(label) <> ''),
    position integer NOT NULL DEFAULT 0 CHECK (position >= 0)
);

INSERT INTO profile.profession (id, label, position) VALUES
    ('backend-developer', 'Бэкенд-разработчик', 10),
    ('frontend-developer', 'Фронтенд-разработчик', 20),
    ('fullstack-developer', 'Фулстек-разработчик', 30),
    ('mobile-developer', 'Мобильный разработчик', 40),
    ('qa-engineer', 'Инженер по тестированию', 50),
    ('devops-engineer', 'DevOps-инженер', 60),
    ('systems-analyst', 'Системный аналитик', 70),
    ('data-analyst', 'Аналитик данных', 80),
    ('data-engineer', 'Инженер данных', 90),
    ('ml-engineer', 'ML-инженер', 100),
    ('product-designer', 'Продуктовый дизайнер', 110),
    ('project-manager', 'Менеджер проектов', 120),
    ('product-manager', 'Менеджер продукта', 130),
    ('technical-writer', 'Технический писатель', 140),
    ('security-engineer', 'Инженер по информационной безопасности', 150),
    ('other', 'Другая профессия', 160);

ALTER TABLE profile.account_details
    ADD COLUMN profession_id varchar(64) REFERENCES profile.profession (id);
