/*
  PishFactor application schema
  Run this script with database context set to PishFactor on 192.168.1.76.
  Safe to rerun: creates only missing objects.
*/
IF DB_NAME() <> N'PishFactor'
    THROW 50001, 'Select the PishFactor database before running this script.', 1;
GO

IF OBJECT_ID(N'dbo.Invoices', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.Invoices (
        InvoiceId BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_Invoices PRIMARY KEY,
        InvoiceNumber NVARCHAR(40) NULL,
        InvoiceDate DATE NOT NULL,
        CustomerName NVARCHAR(200) NULL,
        CustomerNationalId NVARCHAR(30) NULL,
        CustomerPhone NVARCHAR(40) NULL,
        CustomerAddress NVARCHAR(1000) NULL,
        Notes NVARCHAR(2000) NULL,
        Subtotal DECIMAL(19,2) NOT NULL CONSTRAINT DF_Invoices_Subtotal DEFAULT (0),
        DiscountAmount DECIMAL(19,2) NOT NULL CONSTRAINT DF_Invoices_Discount DEFAULT (0),
        FreightAmount DECIMAL(19,2) NOT NULL CONSTRAINT DF_Invoices_Freight DEFAULT (0),
        TaxRate DECIMAL(7,3) NOT NULL CONSTRAINT DF_Invoices_TaxRate DEFAULT (0),
        TaxAmount DECIMAL(19,2) NOT NULL CONSTRAINT DF_Invoices_TaxAmount DEFAULT (0),
        TotalAmount DECIMAL(19,2) NOT NULL CONSTRAINT DF_Invoices_Total DEFAULT (0),
        CreatedAt DATETIME2(0) NOT NULL CONSTRAINT DF_Invoices_CreatedAt DEFAULT (SYSDATETIME())
    );
    CREATE INDEX IX_Invoices_InvoiceDate ON dbo.Invoices(InvoiceDate DESC);
END;
GO

/* Preserve the seller details that were used when each invoice was issued. */
IF COL_LENGTH(N'dbo.Invoices', N'SellerCompanyName') IS NULL ALTER TABLE dbo.Invoices ADD SellerCompanyName NVARCHAR(200) NULL;
IF COL_LENGTH(N'dbo.Invoices', N'SellerEconomicCode') IS NULL ALTER TABLE dbo.Invoices ADD SellerEconomicCode NVARCHAR(50) NULL;
IF COL_LENGTH(N'dbo.Invoices', N'SellerNationalId') IS NULL ALTER TABLE dbo.Invoices ADD SellerNationalId NVARCHAR(50) NULL;
IF COL_LENGTH(N'dbo.Invoices', N'SellerRegistrationNumber') IS NULL ALTER TABLE dbo.Invoices ADD SellerRegistrationNumber NVARCHAR(50) NULL;
IF COL_LENGTH(N'dbo.Invoices', N'SellerPhone') IS NULL ALTER TABLE dbo.Invoices ADD SellerPhone NVARCHAR(50) NULL;
IF COL_LENGTH(N'dbo.Invoices', N'SellerAddress') IS NULL ALTER TABLE dbo.Invoices ADD SellerAddress NVARCHAR(1000) NULL;
IF COL_LENGTH(N'dbo.Invoices', N'SellerLogoPath') IS NULL ALTER TABLE dbo.Invoices ADD SellerLogoPath NVARCHAR(500) NULL;
GO

IF COL_LENGTH(N'dbo.Invoices', N'FreightAmount') IS NULL
    ALTER TABLE dbo.Invoices ADD FreightAmount DECIMAL(19,2) NOT NULL CONSTRAINT DF_Invoices_Freight_Migration DEFAULT (0);
GO

IF OBJECT_ID(N'dbo.InvoiceItems', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.InvoiceItems (
        InvoiceItemId BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_InvoiceItems PRIMARY KEY,
        InvoiceId BIGINT NOT NULL,
        ProductCode NVARCHAR(80) NOT NULL,
        ProductName NVARCHAR(300) NOT NULL,
        Unit NVARCHAR(50) NULL,
        Quantity DECIMAL(19,3) NOT NULL,
        UnitPrice DECIMAL(19,2) NOT NULL,
        LineTotal DECIMAL(19,2) NOT NULL,
        CONSTRAINT FK_InvoiceItems_Invoices FOREIGN KEY (InvoiceId)
            REFERENCES dbo.Invoices(InvoiceId) ON DELETE CASCADE
    );
    CREATE INDEX IX_InvoiceItems_InvoiceId ON dbo.InvoiceItems(InvoiceId);
    CREATE INDEX IX_InvoiceItems_ProductCode ON dbo.InvoiceItems(ProductCode);
END;
GO

IF OBJECT_ID(N'dbo.CompanySettings', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.CompanySettings (
        CompanySettingId INT NOT NULL CONSTRAINT PK_CompanySettings PRIMARY KEY,
        CompanyName NVARCHAR(200) NULL,
        EconomicCode NVARCHAR(50) NULL,
        NationalId NVARCHAR(50) NULL,
        RegistrationNumber NVARCHAR(50) NULL,
        Phone NVARCHAR(50) NULL,
        Address NVARCHAR(1000) NULL,
        LogoPath NVARCHAR(500) NULL,
        ShowSellerDetails BIT NOT NULL CONSTRAINT DF_CompanySettings_ShowSellerDetails DEFAULT (1),
        UpdatedAt DATETIME2(0) NOT NULL CONSTRAINT DF_CompanySettings_UpdatedAt DEFAULT (SYSDATETIME()),
        CONSTRAINT CK_CompanySettings_Singleton CHECK (CompanySettingId = 1)
    );
END;
GO


IF COL_LENGTH(N'dbo.CompanySettings', N'ShowSellerDetails') IS NULL
    ALTER TABLE dbo.CompanySettings ADD ShowSellerDetails BIT NOT NULL CONSTRAINT DF_CompanySettings_ShowSellerDetails_Migration DEFAULT (1);
GO

/* User-maintained products and append-only price history. */
IF OBJECT_ID(N'dbo.LocalProducts', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.LocalProducts (
        LocalProductId BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_LocalProducts PRIMARY KEY,
        ProductCode NVARCHAR(80) NOT NULL,
        ProductName NVARCHAR(300) NOT NULL,
        UnitPrice DECIMAL(19,2) NOT NULL,
        RegistrationDate DATE NOT NULL,
        CreatedAt DATETIME2(0) NOT NULL CONSTRAINT DF_LocalProducts_CreatedAt DEFAULT (SYSDATETIME()),
        CONSTRAINT CK_LocalProducts_UnitPrice CHECK (UnitPrice >= 0)
    );
    CREATE UNIQUE INDEX UX_LocalProducts_ProductCode ON dbo.LocalProducts(ProductCode);
    CREATE INDEX IX_LocalProducts_Search ON dbo.LocalProducts(ProductName, RegistrationDate DESC);
END;
GO

IF OBJECT_ID(N'dbo.LocalProductPriceHistory', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.LocalProductPriceHistory (
        LocalProductPriceHistoryId BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_LocalProductPriceHistory PRIMARY KEY,
        LocalProductId BIGINT NOT NULL,
        UnitPrice DECIMAL(19,2) NOT NULL,
        RegistrationDate DATE NOT NULL,
        CreatedAt DATETIME2(0) NOT NULL CONSTRAINT DF_LocalProductPriceHistory_CreatedAt DEFAULT (SYSDATETIME()),
        CONSTRAINT FK_LocalProductPriceHistory_LocalProducts FOREIGN KEY (LocalProductId)
            REFERENCES dbo.LocalProducts(LocalProductId),
        CONSTRAINT CK_LocalProductPriceHistory_UnitPrice CHECK (UnitPrice >= 0)
    );
    CREATE INDEX IX_LocalProductPriceHistory_Latest
        ON dbo.LocalProductPriceHistory(LocalProductId, RegistrationDate DESC, LocalProductPriceHistoryId DESC);
END;
GO

/* Backfill initial price history for any product created before history tracking existed. */
INSERT INTO dbo.LocalProductPriceHistory (LocalProductId, UnitPrice, RegistrationDate)
SELECT p.LocalProductId, p.UnitPrice, p.RegistrationDate
FROM dbo.LocalProducts AS p
WHERE NOT EXISTS (
    SELECT 1 FROM dbo.LocalProductPriceHistory AS h
    WHERE h.LocalProductId = p.LocalProductId
);
GO
