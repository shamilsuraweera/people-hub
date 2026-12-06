-- Monthly APIT bands (LKR). First band is the tax-free threshold. Verify against current IRD tables before real use.
INSERT INTO apit_slabs (lower, upper, rate) VALUES
 (0,         150000.00, 0),
 (150000.00, 233333.33, 6),
 (233333.33, 275000.00, 18),
 (275000.00, 316666.67, 24),
 (316666.67, 358333.33, 30),
 (358333.33, NULL,      36);
