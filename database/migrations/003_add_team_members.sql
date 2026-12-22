IF OBJECT_ID('dbo.TeamMembers', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.TeamMembers (
        TeamMemberID INT IDENTITY(1,1) PRIMARY KEY,
        Name NVARCHAR(120) NOT NULL,
        Role NVARCHAR(80) NOT NULL,
        Responsibility NVARCHAR(300) NOT NULL,
        ImageURL NVARCHAR(500) NULL,
        SortOrder INT NOT NULL DEFAULT 0,
        IsActive BIT NOT NULL DEFAULT 1,
        CreatedAt DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME()
    );
END;
GO

IF NOT EXISTS (SELECT 1 FROM dbo.TeamMembers)
BEGIN
    INSERT INTO dbo.TeamMembers (Name, Role, Responsibility, SortOrder)
    VALUES
        (N'OM VEASNA', N'Leader', N'Handled the full project', 1),
        (N'Hoeurn Bunsong', N'Member', N'Handled site-side features and pricing', 2),
        (N'Min Ratanak Oudom', N'Member', N'Fixed image-related bugs', 3);
END;
GO
