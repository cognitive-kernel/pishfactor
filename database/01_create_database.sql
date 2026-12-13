/*
  PishFactor database bootstrap
  Run this script while connected to the SQL Server instance at 192.168.1.76
  using an account authorized to create databases.
*/
IF DB_ID(N'PishFactor') IS NULL
BEGIN
    CREATE DATABASE [PishFactor];
END;
GO
