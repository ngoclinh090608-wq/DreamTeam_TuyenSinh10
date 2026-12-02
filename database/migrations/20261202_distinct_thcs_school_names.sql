-- Update display names in the sample THCS catalogue.
-- Keep the school IDs and all existing relationships.
UPDATE TruongTHCS
SET tenTruongTHCS = CASE maTruongTHCS
    WHEN 'THCS_DEMO1' THEN 'Trường THCS Hải Đăng'
    WHEN 'THCS_DEMO2' THEN 'Trường THCS Trúc Lâm'
    WHEN 'THCS_DEMO3' THEN 'Trường THCS An Phú'
    WHEN 'THCS_DEMO4' THEN 'Trường THCS Hướng Dương'
    WHEN 'THCS_DEMO5' THEN 'Trường THCS Tương Lai'
    WHEN 'THCS_A' THEN 'Trường THCS Thanh Hà'
    WHEN 'THCS_B' THEN 'Trường THCS Hồng Hà'
    WHEN 'THCS_C' THEN 'Trường THCS Bạch Đằng'
    WHEN 'THCS_D' THEN 'Trường THCS Phú An'
END
WHERE (maTruongTHCS, tenTruongTHCS) IN (
    ('THCS_DEMO1', 'Trường THCS Sao Mai (mẫu)'),
    ('THCS_DEMO2', 'Trường THCS Bình Minh (mẫu)'),
    ('THCS_DEMO3', 'Trường THCS Hòa An (mẫu)'),
    ('THCS_DEMO4', 'Trường THCS Ánh Dương (mẫu)'),
    ('THCS_DEMO5', 'Trường THCS Tương Lai (mẫu)'),
    ('THCS_A', 'Trường THCS Mẫu A'),
    ('THCS_B', 'Trường THCS Mẫu B'),
    ('THCS_C', 'Trường THCS Mẫu C'),
    ('THCS_D', 'Trường THCS Mẫu D')
);
