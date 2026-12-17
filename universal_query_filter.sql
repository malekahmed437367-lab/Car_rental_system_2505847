-- Set any filter to a value, or leave as NULL to show all
SET @search       = NULL;        -- e.g. 'Toyota'
SET @country      = NULL;        -- e.g. 'Egypt'
SET @office_id    = NULL;        -- e.g. 1
SET @category_id  = NULL;        -- e.g. 2
SET @transmission = NULL;        -- e.g. 'Automatic'
SET @fuel_type    = NULL;        -- e.g. 'Petrol'
SET @year         = NULL;        -- e.g. 2024
SET @seats        = NULL;        -- e.g. 5  (minimum seats)
SET @color        = NULL;        -- e.g. 'Black'
SET @min_price    = NULL;        -- e.g. 800
SET @max_price    = NULL;        -- e.g. 2200
SET @status       = NULL;        -- 'Active', 'Rented', 'Out of service', or NULL (shows all statuses)
SET @start_date   = NULL;        -- e.g. '2026-12-20'
SET @end_date     = NULL;        -- e.g. '2026-12-23' (must be > @start_date)

SELECT c.*, cat.category_name, o.office_name, o.city, o.country
FROM cars c
JOIN car_categories cat ON cat.id = c.category_id
JOIN offices o          ON o.id   = c.office_id
WHERE 1 = 1
    AND (@search       IS NULL OR @search = ''       OR c.brand LIKE CONCAT('%', @search, '%') OR c.model LIKE CONCAT('%', @search, '%'))
    AND (@country      IS NULL OR @country = ''      OR o.country      =  @country)
    AND (@office_id    IS NULL OR                       c.office_id    =  @office_id)
    AND (@category_id  IS NULL OR                       c.category_id  =  @category_id)
    AND (@transmission IS NULL OR @transmission = '' OR c.transmission =  @transmission)
    AND (@fuel_type    IS NULL OR @fuel_type = ''    OR c.fuel_type    =  @fuel_type)
    AND (@year         IS NULL OR                       c.year         =  @year)
    AND (@seats        IS NULL OR                       c.seats        >= @seats)
    AND (@color        IS NULL OR @color = ''        OR c.color        =  @color)
    AND (@min_price    IS NULL OR                       c.daily_rate   >= @min_price)
    AND (@max_price    IS NULL OR                       c.daily_rate   <= @max_price)
    AND (@status       IS NULL OR @status = ''       OR c.status       =  @status)
    AND (
        @start_date IS NULL
        OR @end_date IS NULL
        OR @end_date <= @start_date
        OR c.id NOT IN (
            SELECT r.car_id
            FROM reservations r
            WHERE r.status IN ('Confirmed', 'Picked Up')
              AND r.start_date <= @end_date
              AND r.end_date   >= @start_date
        )
    )
ORDER BY c.daily_rate ASC;

--by student 2505847: Malek Ahmed Farid Ahmed