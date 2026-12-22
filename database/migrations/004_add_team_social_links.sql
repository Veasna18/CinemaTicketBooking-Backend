IF COL_LENGTH('dbo.TeamMembers', 'FacebookURL') IS NULL
BEGIN
    ALTER TABLE dbo.TeamMembers ADD FacebookURL NVARCHAR(500) NULL;
END;
GO

IF COL_LENGTH('dbo.TeamMembers', 'TelegramURL') IS NULL
BEGIN
    ALTER TABLE dbo.TeamMembers ADD TelegramURL NVARCHAR(500) NULL;
END;
GO

IF COL_LENGTH('dbo.TeamMembers', 'GitHubURL') IS NULL
BEGIN
    ALTER TABLE dbo.TeamMembers ADD GitHubURL NVARCHAR(500) NULL;
END;
GO
