CREATE TABLE event_recap_photos (
  photo_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  event_id INT NOT NULL,
  image_path VARCHAR(255) NOT NULL UNIQUE,
  uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX event_photo_order (event_id, photo_id),
  CONSTRAINT recap_photo_event_fk FOREIGN KEY (event_id)
    REFERENCES events (event_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
